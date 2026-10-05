/**
 * Editor side of the "Ad / sponsor" and "Ad group" blocks. Plain JavaScript, no build step.
 */
(function (blocks, element, components, blockEditor, data, ServerSideRender, domReady) {
	'use strict';

	var h = element.createElement;
	var useState = element.useState;
	var SelectControl = components.SelectControl;
	var RangeControl = components.RangeControl;
	var Placeholder = components.Placeholder;
	var PanelBody = components.PanelBody;
	var ComboboxControl = components.ComboboxControl;
	var TextControl = components.TextControl;
	var Button = components.Button;
	var Notice = components.Notice;

	var alignOptions = [
		{ label: 'Centre', value: 'center' },
		{ label: 'Left', value: 'left' },
		{ label: 'Right', value: 'right' },
		{ label: 'None', value: '' }
	];

	// How wide an ad in a post shows (px; 0 = the article's full width). Medium is AdSanity's old 430x400 size.
	var sizeOptions = [
		{ label: 'Small (300px wide)', value: '300' },
		{ label: 'Medium (430px wide)', value: '430' },
		{ label: 'Large (600px wide)', value: '600' },
		{ label: 'Full width of the article', value: '0' }
	];

	function sizeControl(width, set) {
		var options = sizeOptions.slice();
		// Posts moved off AdSanity keep its size for the ad, which may not be one of the above.
		if (!options.some(function (o) { return o.value === String(width); })) {
			options.unshift({ label: 'As before (' + width + 'px wide)', value: String(width) });
		}
		return h(SelectControl, {
			label: 'Size',
			value: String(width),
			options: options,
			help: 'On phones the ad always shrinks to fit the screen.',
			onChange: function (v) { set({ width: parseInt(v, 10) || 0 }); },
			__nextHasNoMarginBottom: true
		});
	}

	function decode(text) {
		var el = document.createElement('textarea');
		el.innerHTML = text || '';
		return el.value;
	}

	// Archived ads too: an old ad can still be placed in a post.
	function useAds() {
		return data.useSelect(function (select) {
			return select('core').getEntityRecords('postType', 'tfp_ad', { per_page: -1, status: ['publish', 'tfp_archived'], orderby: 'title', order: 'asc', _fields: 'id,title,status,tfp_advertiser' });
		}, []);
	}

	function useAdvertisers() {
		return data.useSelect(function (select) {
			return select('core').getEntityRecords('taxonomy', 'tfp_advertiser', { per_page: -1, orderby: 'name', order: 'asc', _fields: 'id,name' });
		}, []);
	}

	function useGroups() {
		return data.useSelect(function (select) {
			return select('core').getEntityRecords('taxonomy', 'tfp_ad_group', { per_page: 100, _fields: 'id,name,slug,count' });
		}, []);
	}

	function preview(name, attributes, empty) {
		return h(ServerSideRender, {
			block: name,
			attributes: attributes,
			EmptyResponsePlaceholder: function () {
				return h(Placeholder, { icon: 'megaphone', label: 'Ad', instructions: empty });
			}
		});
	}

	// A post's sponsor is set in its Ad / sponsor block, not in a separate box.
	domReady(function () {
		var editor = data.dispatch('core/editor');
		if (editor && editor.removeEditorPanel) {
			editor.removeEditorPanel('taxonomy-panel-tfp_advertiser');
		}
	});

	blocks.registerBlockType('tfp/ad', {
		apiVersion: 3,
		title: 'Ad / sponsor',
		description: 'At the bottom of every post: the post’s sponsor (or No sponsor), and the ad artwork if there is any. Once the post is published it keeps this artwork for good. Views and clicks are counted automatically.',
		category: 'widgets',
		icon: 'megaphone',
		keywords: ['ad', 'sponsor', 'advertiser', 'advertorial'],
		attributes: {
			id: { type: 'number', default: 0 },
			align: { type: 'string', default: 'center' },
			// Filled in when the post is published: the ad's image at that time.
			image: { type: 'number', default: 0 },
			// The sponsor when there is no ad artwork; with an ad, its advertiser is the sponsor.
			sponsor: { type: 'number', default: 0 },
			// Editorial post: no sponsor.
			none: { type: 'boolean', default: false },
			// Widest the ad shows (px); 0 = the article's full width.
			width: { type: 'number', default: 430 }
		},
		edit: function (props) {
			var a = props.attributes;
			var set = props.setAttributes;
			var blockProps = blockEditor.useBlockProps();
			var ads = useAds();
			var advertisers = useAdvertisers();
			var saveEntityRecord = data.useDispatch('core').saveEntityRecord;
			var post = data.useSelect(function (select) {
				var editor = select('core/editor');
				return {
					status: editor && editor.getCurrentPostAttribute ? editor.getCurrentPostAttribute('status') : '',
					title: editor && editor.getEditedPostAttribute ? editor.getEditedPostAttribute('title') : ''
				};
			}, []);
			var form = useState({ newAdvertiser: false, name: '', site: '', media: null, link: '', busy: false, error: '' });
			var f = form[0];
			function setForm(changes) {
				form[1](function (prev) { return Object.assign({}, prev, changes); });
			}

			// A post not yet published shows the ad's current artwork; it is fixed when the post is published.
			// (A block copied from last month's post would otherwise bring last month's artwork with it.)
			element.useEffect(function () {
				if (a.image && ['draft', 'auto-draft', 'pending'].indexOf(post.status) !== -1) {
					set({ image: 0 });
				}
			}, [post.status, a.image]);

			function advertiserName(id) {
				var t = (advertisers || []).find(function (x) { return x.id === id; });
				return t ? decode(t.name) : '';
			}
			var ad = a.id ? (ads || []).find(function (x) { return x.id === a.id; }) : null;
			var adSponsor = ad && ad.tfp_advertiser && ad.tfp_advertiser.length ? ad.tfp_advertiser[0] : 0;

			var sponsorPicker = h(ComboboxControl, {
				label: 'Sponsor',
				value: a.sponsor ? String(a.sponsor) : null,
				options: (advertisers || []).map(function (t) { return { value: String(t.id), label: decode(t.name) }; }),
				onChange: function (v) { set({ sponsor: parseInt(v, 10) || 0, none: false }); },
				help: advertisers ? 'Type to find the advertiser.' : 'Loading advertisers…',
				__nextHasNoMarginBottom: true
			});

			var adOptions = (ads || []).map(function (x) {
				var title = decode((x.title && x.title.rendered) || ('Ad #' + x.id));
				return { value: String(x.id), label: x.status === 'tfp_archived' ? title + ' (archived)' : title };
			});
			var adPicker = h(ComboboxControl, {
				label: a.id ? 'Ad' : 'Or use an ad that already exists',
				value: a.id ? String(a.id) : null,
				options: adOptions,
				// A different ad takes that ad's current image when the post is published.
				onChange: function (v) { set({ id: parseInt(v, 10) || 0, image: 0, none: false }); },
				__nextHasNoMarginBottom: true
			});

			function addAdvertiser() {
				setForm({ busy: true, error: '' });
				saveEntityRecord('taxonomy', 'tfp_advertiser', { name: f.name.trim(), meta: { tfp_domains: f.site.trim() } }, { throwOnError: true })
					.then(function (term) {
						set({ sponsor: term.id, none: false });
						setForm({ busy: false, newAdvertiser: false, name: '', site: '' });
					})
					.catch(function (e) { setForm({ busy: false, error: (e && e.message) || 'The advertiser could not be added.' }); });
			}

			function createAd() {
				var title = (decode(post.title) || 'Ad') + ' – ' + advertiserName(a.sponsor);
				setForm({ busy: true, error: '' });
				saveEntityRecord('postType', 'tfp_ad', {
					title: title,
					status: 'publish',
					featured_media: f.media.id,
					tfp_url: f.link.trim(),
					tfp_advertiser: a.sponsor ? [a.sponsor] : []
				}, { throwOnError: true })
					.then(function (record) {
						set({ id: record.id, image: 0, none: false });
						setForm({ busy: false, media: null, link: '' });
					})
					.catch(function (e) { setForm({ busy: false, error: (e && e.message) || 'The ad could not be created.' }); });
			}

			var error = f.error ? h(Notice, { status: 'error', isDismissible: true, onRemove: function () { setForm({ error: '' }); } }, f.error) : null;

			var inspector = h(blockEditor.InspectorControls, null,
				h(PanelBody, { title: 'Ad / sponsor' },
					a.id ? h('p', null, 'Sponsor: ' + (adSponsor ? advertiserName(adSponsor) : 'none (the ad has no advertiser)')) : null,
					a.id ? adPicker : null,
					a.id ? h(Button, { variant: 'secondary', isDestructive: true, onClick: function () { set({ id: 0, image: 0, sponsor: adSponsor || a.sponsor }); } }, 'Remove the ad, keep the sponsor') : null,
					a.id ? sizeControl(a.width, set) : null,
					h(SelectControl, {
						label: 'Alignment',
						value: a.align,
						options: alignOptions,
						onChange: function (v) { set({ align: v }); },
						__nextHasNoMarginBottom: true
					})
				)
			);

			// Editorial post.
			if (a.none) {
				return h('div', blockProps, inspector,
					h(Placeholder, { icon: 'megaphone', label: 'Ad / sponsor', instructions: 'No sponsor: editorial post. Readers see nothing here.' },
						h(Button, { variant: 'secondary', onClick: function () { set({ none: false }); } }, 'Choose a sponsor instead')));
			}

			// An ad is placed: show it.
			if (a.id) {
				return h('div', blockProps, inspector, preview('tfp/ad', a, 'This ad has no image.'));
			}

			// Choose the sponsor, then (optionally) the ad artwork.
			var steps = [
				h('div', { key: 'sponsor', style: { width: '100%' } },
					sponsorPicker,
					h('div', { style: { display: 'flex', gap: '8px', flexWrap: 'wrap', marginTop: '8px' } },
						h(Button, { variant: 'secondary', onClick: function () { setForm({ newAdvertiser: !f.newAdvertiser }); } }, f.newAdvertiser ? 'Cancel new advertiser' : 'New advertiser'),
						h(Button, { variant: 'tertiary', onClick: function () { set({ none: true, sponsor: 0 }); } }, 'No sponsor (editorial post)')
					),
					f.newAdvertiser ? h('div', { style: { marginTop: '12px', padding: '12px', border: '1px solid #ddd' } },
						h(TextControl, { label: 'Business name', value: f.name, onChange: function (v) { setForm({ name: v }); }, __nextHasNoMarginBottom: true }),
						h(TextControl, { label: 'Web address (optional)', help: 'e.g. gunworks.co.nz. Clicks to it from anywhere on the site count for them.', value: f.site, onChange: function (v) { setForm({ site: v }); }, __nextHasNoMarginBottom: true }),
						h(Button, { variant: 'primary', isBusy: f.busy, disabled: f.busy || !f.name.trim(), onClick: addAdvertiser, style: { marginTop: '8px' } }, 'Add advertiser')
					) : null
				)
			];
			if (a.sponsor) {
				steps.push(h('div', { key: 'art', style: { width: '100%', marginTop: '16px', paddingTop: '12px', borderTop: '1px solid #ddd' } },
					h('p', { style: { margin: '0 0 8px' } }, h('strong', null, 'Ad artwork (optional). '), 'No artwork? Nothing more to do: the post is credited to ' + advertiserName(a.sponsor) + '.'),
					h(blockEditor.MediaUploadCheck, null,
						h(blockEditor.MediaUpload, {
							allowedTypes: ['image'],
							value: f.media ? f.media.id : undefined,
							onSelect: function (media) { setForm({ media: media }); },
							render: function (o) {
								return h(Button, { variant: 'secondary', onClick: o.open }, f.media ? 'Choose a different image' : 'Upload or choose the ad image');
							}
						})
					),
					f.media ? h('div', { style: { marginTop: '8px' } },
						h('img', { src: (f.media.sizes && f.media.sizes.medium ? f.media.sizes.medium.url : f.media.url), alt: '', style: { maxWidth: '200px', maxHeight: '160px', display: 'block', marginBottom: '8px' } }),
						h(TextControl, { label: 'Link (where a click on the ad goes)', type: 'url', placeholder: 'https://', value: f.link, onChange: function (v) { setForm({ link: v }); }, __nextHasNoMarginBottom: true }),
						h(Button, { variant: 'primary', isBusy: f.busy, disabled: f.busy, onClick: createAd, style: { marginTop: '8px' } }, 'Create the ad')
					) : null,
					h('div', { style: { marginTop: '12px' } }, adPicker)
				));
			}
			return h('div', blockProps, inspector,
				h(Placeholder, {
					icon: 'megaphone',
					label: 'Ad / sponsor',
					instructions: a.sponsor ? 'Sponsor: ' + advertiserName(a.sponsor) + '. Readers see the ad artwork if you add it; otherwise nothing.' : 'Every post gets one. Choose the sponsor, or No sponsor for an editorial post.'
				}, error, steps)
			);
		},
		save: function () { return null; }
	});

	blocks.registerBlockType('tfp/ad-group', {
		apiVersion: 3,
		title: 'Ad group',
		description: 'The ads in a group, rotating, stacked, or one picked at random.',
		category: 'widgets',
		icon: 'images-alt2',
		attributes: {
			group: { type: 'string', default: '' },
			display: { type: 'string', default: 'slider' },
			interval: { type: 'number', default: 6 },
			align: { type: 'string', default: 'center' }
		},
		edit: function (props) {
			var groups = useGroups();
			var a = props.attributes;
			var blockProps = blockEditor.useBlockProps();
			var picker = h(SelectControl, {
				label: 'Ad group',
				value: a.group,
				options: [{ label: groups ? 'Choose a group…' : 'Loading groups…', value: '' }].concat((groups || []).map(function (g) {
					return { label: g.name + ' (' + g.count + ')', value: g.slug };
				})),
				onChange: function (v) { props.setAttributes({ group: v }); },
				__nextHasNoMarginBottom: true
			});
			return h('div', blockProps,
				h(blockEditor.InspectorControls, null,
					h(PanelBody, { title: 'Ad group' },
						picker,
						h(SelectControl, {
							label: 'Show',
							value: a.display,
							options: [
								{ label: 'One at a time, rotating', value: 'slider' },
								{ label: 'One, picked at random on each page load', value: 'random' },
								{ label: 'All, one after another', value: 'stack' }
							],
							onChange: function (v) { props.setAttributes({ display: v }); },
							__nextHasNoMarginBottom: true
						}),
						a.display === 'slider' && h(RangeControl, {
							label: 'Seconds per ad',
							value: a.interval,
							min: 2,
							max: 30,
							onChange: function (v) { props.setAttributes({ interval: v || 6 }); },
							__nextHasNoMarginBottom: true
						}),
						h(SelectControl, {
							label: 'Alignment',
							value: a.align,
							options: alignOptions,
							onChange: function (v) { props.setAttributes({ align: v }); },
							__nextHasNoMarginBottom: true
						})
					)
				),
				a.group
					? preview('tfp/ad-group', a, 'No ads in this group are showing today.')
					: h(Placeholder, { icon: 'images-alt2', label: 'Ad group', instructions: 'Choose the group of ads to show here.' }, picker)
			);
		},
		save: function () { return null; }
	});
})(window.wp.blocks, window.wp.element, window.wp.components, window.wp.blockEditor, window.wp.data, window.wp.serverSideRender, window.wp.domReady);
