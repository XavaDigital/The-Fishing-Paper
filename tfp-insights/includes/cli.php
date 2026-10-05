<?php
/**
 * WP-CLI commands for moving off AdSanity.
 *
 *   wp tfp-insights import-adsanity [--dry-run]   ads, advertisers, groups and all view/click history
 *   wp tfp-insights convert-posts [--dry-run]     AdSanity blocks/shortcodes in posts -> TFP ads
 *   wp tfp-insights restore-posts                 undo convert-posts
 *   wp tfp-insights pin-images [--dry-run|--undo] posts keep the ad images they have now
 *   wp tfp-insights ad-sizes [--dry-run|--undo]   Ad blocks show ads at the size AdSanity used
 *   wp tfp-insights suggest-sponsors [--apply]    sponsors for past posts, from their ads
 *   wp tfp-insights summary [--from=] [--to=]     quick totals
 *
 * Reads AdSanity's data straight from the database, so it works with AdSanity
 * active or deactivated. Safe to run again: ads already imported are reused
 * and imported history is replaced, not added twice.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TFP_Insights_CLI {

	/** Hosts shared by many advertisers: an advertiser there is host + first path part. */
	const SHARED_HOSTS = array( 'facebook.com', 'm.facebook.com', 'instagram.com', 'youtube.com', 'google.com', 'goo.gl', 'bit.ly', 'linktr.ee', 'issuu.com' );

	/** AdSanity's "no end date" is a far-future timestamp; treat anything past this as none. */
	const FOREVER = '2035-01-01';

	/** Ads used in a post this recent stay in the main Ads list after import; older ones are archived. */
	const RECENT_DAYS = 120;

	/**
	 * Imports AdSanity ads, advertisers, groups and history.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Show what would be imported without changing anything.
	 *
	 * @subcommand import-adsanity
	 */
	public function import_adsanity( $args, $assoc ) {
		global $wpdb;
		$dry = ! empty( $assoc['dry-run'] );

		$ads = $wpdb->get_results(
			"SELECT ID, post_title, post_status, post_date FROM {$wpdb->posts} WHERE post_type = 'ads' AND post_status NOT IN ('trash','auto-draft') ORDER BY ID",
			ARRAY_A
		);
		if ( ! $ads ) {
			WP_CLI::error( 'No AdSanity ads found.' );
		}

		$usage  = $this->adsanity_usage();
		$map    = get_option( 'tfp_ins_adsanity_map', array() );
		$recent = gmdate( 'Y-m-d', strtotime( '-' . self::RECENT_DAYS . ' days' ) );
		$today  = wp_date( 'Y-m-d' );
		$plan   = array();

		foreach ( $ads as $ad ) {
			$id       = (int) $ad['ID'];
			$meta     = get_post_meta( $id );
			$url      = $this->repair_url( (string) ( $meta['_url'][0] ?? '' ) );
			$thumb    = (int) ( $meta['_thumbnail_id'][0] ?? 0 );
			$file     = $thumb ? (string) get_post_meta( $thumb, '_wp_attached_file', true ) : '';
			$groups   = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT t.name FROM {$wpdb->term_relationships} tr
					JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'ad-group'
					JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tr.object_id = %d",
					$id
				)
			);
			$used_in  = $usage[ $id ] ?? array();
			$tracking = '' === $url && ( ! $thumb || false !== stripos( $file, 'transparent' ) );

			$start = ! empty( $meta['_start_date'][0] ) ? wp_date( 'Y-m-d', (int) $meta['_start_date'][0] ) : '';
			$end   = ! empty( $meta['_end_date'][0] ) ? wp_date( 'Y-m-d', (int) $meta['_end_date'][0] ) : '';
			$end   = $end >= self::FOREVER ? '' : $end;

			$recently_used = false;
			foreach ( $used_in as $post_id ) {
				if ( get_post_field( 'post_date', $post_id ) >= $recent ) {
					$recently_used = true;
				}
			}
			$keep_active = 'publish' === $ad['post_status'] && ( ! $end || $end >= $today ) && ( $groups || $recently_used );

			$plan[ $id ] = array(
				'title'    => html_entity_decode( $ad['post_title'], ENT_QUOTES ),
				'date'     => $ad['post_date'],
				'url'      => $url,
				'new_tab'  => '1' === ( $meta['_target'][0] ?? '' ) ? '1' : '0',
				'thumb'    => $thumb,
				'groups'   => $groups,
				'used_in'  => $used_in,
				'tracking' => $tracking,
				'start'    => $start > $today ? $start : '',
				'end'      => $end,
				'status'   => $keep_active ? 'publish' : TFP_INS_ARCHIVE,
				'domain'   => $url ? $this->advertiser_address( $url ) : '',
				'meta'     => $meta,
			);
		}

		$tracking = array_filter( wp_list_pluck( $plan, 'tracking' ) );
		$real     = array_diff_key( $plan, $tracking );
		$domains  = array_unique( array_filter( wp_list_pluck( $real, 'domain' ) ) );
		sort( $domains );

		WP_CLI::log( sprintf( 'AdSanity ads: %d. Per-post tracking ads (become page views): %d. Real ads to import: %d (%d stay active, %d archived). Advertisers by web address: %d.',
			count( $plan ),
			count( $tracking ),
			count( $real ),
			count( array_filter( $real, function ( $p ) { return 'publish' === $p['status']; } ) ),
			count( array_filter( $real, function ( $p ) { return TFP_INS_ARCHIVE === $p['status']; } ) ),
			count( $domains )
		) );

		if ( $dry ) {
			$rows = array();
			foreach ( $real as $id => $p ) {
				$rows[] = array(
					'adsanity_id' => $id,
					'title'       => $p['title'],
					'advertiser'  => $p['domain'],
					'groups'      => implode( ', ', $p['groups'] ),
					'status'      => 'publish' === $p['status'] ? 'active' : 'archived',
					'used_in'     => count( $p['used_in'] ),
				);
			}
			WP_CLI\Utils\format_items( 'table', $rows, array_keys( $rows[0] ) );
			$orphans = array_filter( $tracking, function ( $v, $id ) use ( $plan ) { return ! $plan[ $id ]['used_in']; }, ARRAY_FILTER_USE_BOTH );
			WP_CLI::log( sprintf( 'Tracking ads not found in any post (their views cannot be given a page and are skipped): %d', count( $orphans ) ) );
			WP_CLI::success( 'Dry run: nothing changed.' );
			return;
		}

		// Advertisers.
		// Advertisers are found or created only for ads imported now, so running the
		// import again after advertisers were renamed or merged adds none back.
		$adv_ids = array();
		$created = 0;

		// Ads.
		foreach ( $real as $id => $p ) {
			$new_id = isset( $map[ $id ] ) && get_post( $map[ $id ] ) ? (int) $map[ $id ] : 0;
			if ( ! $new_id ) {
				$new_id = wp_insert_post(
					array(
						'post_type'   => TFP_INS_AD,
						'post_title'  => $p['title'],
						'post_status' => $p['status'],
						'post_date'   => $p['date'],
					),
					true
				);
				if ( is_wp_error( $new_id ) ) {
					WP_CLI::warning( "AdSanity ad {$id}: " . $new_id->get_error_message() );
					continue;
				}
				$created++;
				update_post_meta( $new_id, '_tfp_url', esc_url_raw( $p['url'] ) );
				update_post_meta( $new_id, '_tfp_new_tab', $p['new_tab'] );
				update_post_meta( $new_id, '_tfp_start', $p['start'] );
				update_post_meta( $new_id, '_tfp_end', $p['end'] );
				update_post_meta( $new_id, '_tfp_adsanity_id', $id );
				if ( $p['thumb'] ) {
					set_post_thumbnail( $new_id, $p['thumb'] );
				}
				if ( $p['groups'] ) {
					wp_set_object_terms( $new_id, $p['groups'], TFP_INS_GROUP );
				}
				if ( $p['domain'] ) {
					if ( ! isset( $adv_ids[ $p['domain'] ] ) ) {
						$adv_ids[ $p['domain'] ] = $this->advertiser_term( $p['domain'] );
					}
					if ( $adv_ids[ $p['domain'] ] ) {
						wp_set_object_terms( $new_id, array( $adv_ids[ $p['domain'] ] ), TFP_INS_ADV );
					}
				}
			}
			$map[ $id ] = (int) $new_id;
		}
		foreach ( array_keys( $tracking ) as $id ) {
			$map[ $id ] = 0;
		}
		update_option( 'tfp_ins_adsanity_map', $map, false );

		// History: replace everything imported before. Only days before Insights
		// started counting, so no day is counted by both.
		$stats      = tfp_ins_table( 'stats' );
		$live_since = (string) get_option( 'tfp_ins_live_since' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$stats} WHERE source = %d", TFP_INS_SOURCE_ADSANITY ) );

		$counts = array(
			'page_views' => 0,
			'ad_views'   => 0,
			'clicks'     => 0,
			'skipped'    => 0,
			'after_live' => 0,
		);
		foreach ( $plan as $id => $p ) {
			foreach ( $p['meta'] as $key => $values ) {
				if ( ! preg_match( '/^_(views|clicks)-(\d+)$/', $key, $m ) ) {
					continue;
				}
				$hits = (int) $values[0];
				$day  = gmdate( 'Y-m-d', (int) $m[2] + HOUR_IN_SECONDS );
				if ( $hits <= 0 ) {
					continue;
				}
				if ( $live_since && $day >= $live_since ) {
					$counts['after_live'] += $hits;
					continue;
				}

				if ( $p['tracking'] ) {
					if ( 'views' !== $m[1] || ! $p['used_in'] ) {
						$counts['skipped'] += $hits;
						continue;
					}
					tfp_ins_record( $day, TFP_INS_PAGE_VIEW, $p['used_in'][0], 0, 0, $hits, TFP_INS_SOURCE_ADSANITY );
					$counts['page_views'] += $hits;
					continue;
				}

				// A real ad placed on exactly one post and in no group was only ever seen there.
				$page = ! $p['groups'] && 1 === count( $p['used_in'] ) ? $p['used_in'][0] : 0;
				if ( 'views' === $m[1] ) {
					tfp_ins_record( $day, TFP_INS_AD_VIEW, $page, $map[ $id ], 0, $hits, TFP_INS_SOURCE_ADSANITY );
					$counts['ad_views'] += $hits;
				} else {
					$link = $p['url'] ? tfp_ins_link_id( esc_url_raw( $p['url'] ) ) : 0;
					tfp_ins_record( $day, TFP_INS_CLICK, $page, $map[ $id ], $link, $hits, TFP_INS_SOURCE_ADSANITY );
					$counts['clicks'] += $hits;
				}
			}
		}

		$first = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(day) FROM {$stats} WHERE source = %d", TFP_INS_SOURCE_ADSANITY ) );
		WP_CLI::log( sprintf( 'History imported from %s to the day before %s: %s page views, %s ad views, %s clicks. Skipped (no page to give them to): %s. Left out (from %s on, Insights counts these): %s.',
			$first,
			$live_since,
			number_format( $counts['page_views'] ),
			number_format( $counts['ad_views'] ),
			number_format( $counts['clicks'] ),
			number_format( $counts['skipped'] ),
			$live_since,
			number_format( $counts['after_live'] )
		) );
		WP_CLI::success( sprintf( 'Imported %d ads (%d new) and %d advertisers for the new ones. Check the advertiser names under Insights → Advertisers.', count( $real ), $created, count( array_unique( array_filter( $adv_ids ) ) ) ) );
	}

	/**
	 * Replaces AdSanity blocks and shortcodes in post content with TFP ads.
	 * Tracking ads are removed (page views are counted without them).
	 * The original content is kept in post meta for restore-posts.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : List the posts that would change without changing them.
	 *
	 * @subcommand convert-posts
	 */
	public function convert_posts( $args, $assoc ) {
		global $wpdb;
		$dry = ! empty( $assoc['dry-run'] );
		$map = get_option( 'tfp_ins_adsanity_map', array() );
		if ( ! $map ) {
			WP_CLI::error( 'Run import-adsanity first.' );
		}

		$posts   = $wpdb->get_results(
			"SELECT ID, post_title, post_content FROM {$wpdb->posts}
			WHERE post_type NOT IN ('revision','ads') AND post_status NOT IN ('trash','auto-draft','inherit')
			AND (post_content LIKE '%wp:adsanity/%' OR post_content LIKE '%[adsanity%')",
			ARRAY_A
		);
		$changed = 0;
		$unknown = array();
		$gone    = array();

		foreach ( $posts as $post ) {
			$new = preg_replace_callback(
				'#<!-- wp:adsanity/single-ad (\{.*?\}) /-->\n?#s',
				function ( $m ) use ( $map, &$unknown, &$gone, $post ) {
					$attrs = json_decode( $m[1], true );
					$old   = (int) ( $attrs['post_id'] ?? 0 );
					if ( ! array_key_exists( $old, $map ) ) {
						if ( 'ads' !== get_post_type( $old ) ) {
							$gone[] = $post['ID'] . ':' . $old;
							return ''; // The AdSanity ad was deleted; the block already showed nothing.
						}
						$unknown[] = $post['ID'] . ':' . $old;
						return $m[0];
					}
					if ( ! $map[ $old ] ) {
						return '';
					}
					$align = preg_replace( '/^align/', '', (string) ( $attrs['align'] ?? 'center' ) );
					$new   = array(
						'id'    => $map[ $old ],
						'align' => $align,
					);
					if ( get_post_thumbnail_id( $map[ $old ] ) ) {
						$new['image'] = (int) get_post_thumbnail_id( $map[ $old ] );
					}
					return '<!-- wp:tfp/ad ' . serialize_block_attributes( $new ) . " /-->\n";
				},
				$post['post_content']
			);
			$new = preg_replace_callback(
				'#\[adsanity\b([^\]]*)\]#',
				function ( $m ) use ( $map, &$unknown, &$gone, $post ) {
					$atts = shortcode_parse_atts( $m[1] );
					$old  = (int) ( $atts['id'] ?? 0 );
					if ( ! array_key_exists( $old, $map ) ) {
						if ( 'ads' !== get_post_type( $old ) ) {
							$gone[] = $post['ID'] . ':' . $old;
							return '';
						}
						$unknown[] = $post['ID'] . ':' . $old;
						return $m[0];
					}
					return $map[ $old ] ? '[tfp_ad id="' . $map[ $old ] . '"]' : '';
				},
				$new
			);

			if ( $new === $post['post_content'] ) {
				continue;
			}
			$changed++;
			if ( $dry ) {
				WP_CLI::log( sprintf( '%d  %s', $post['ID'], html_entity_decode( $post['post_title'], ENT_QUOTES ) ) );
				continue;
			}
			if ( '' === get_post_meta( $post['ID'], '_tfp_pre_convert_content', true ) ) {
				update_post_meta( $post['ID'], '_tfp_pre_convert_content', wp_slash( $post['post_content'] ) );
			}
			$wpdb->update( $wpdb->posts, array( 'post_content' => $new ), array( 'ID' => $post['ID'] ) );
			clean_post_cache( $post['ID'] );
		}

		$builder = $wpdb->get_results(
			"SELECT p.ID, p.post_type, p.post_title FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id
			WHERE m.meta_key = '_elementor_data' AND m.meta_value LIKE '%adsanity%' AND p.post_type <> 'revision'",
			ARRAY_A
		);

		if ( $gone ) {
			WP_CLI::log( ( $dry ? 'Would remove' : 'Removed' ) . ' blocks for AdSanity ads that had been deleted (they showed nothing), post:ad = ' . implode( ', ', array_unique( $gone ) ) );
		}
		if ( $unknown ) {
			WP_CLI::warning( 'AdSanity ads not in the import (left as they were), post:ad = ' . implode( ', ', array_unique( $unknown ) ) );
		}
		foreach ( $builder as $b ) {
			WP_CLI::warning( sprintf( 'Elementor/JetEngine item uses AdSanity and needs changing by hand: %d %s "%s"', $b['ID'], $b['post_type'], $b['post_title'] ) );
		}
		WP_CLI::success( sprintf( '%s %d of %d posts.', $dry ? 'Would change' : 'Changed', $changed, count( $posts ) ) );
	}

	/**
	 * Puts back the post content saved by convert-posts.
	 *
	 * @subcommand restore-posts
	 */
	public function restore_posts() {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_tfp_pre_convert_content'", ARRAY_A );
		foreach ( $rows as $row ) {
			$wpdb->update( $wpdb->posts, array( 'post_content' => $row['meta_value'] ), array( 'ID' => $row['post_id'] ) );
			delete_post_meta( $row['post_id'], '_tfp_pre_convert_content' );
			clean_post_cache( $row['post_id'] );
		}
		WP_CLI::success( sprintf( 'Restored %d posts.', count( $rows ) ) );
	}

	/**
	 * Gives every Ad block in published posts its ad's current image, so those posts keep
	 * that artwork when an ad's image is replaced later, and marks them as published.
	 * Posts not yet published lose any fixed image (they show each ad's current artwork
	 * until they are published). Posts published from now on do this by themselves.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Count the posts that would change without changing them.
	 *
	 * [--undo]
	 * : Remove the fixed images again, so posts show each ad's current image.
	 *
	 * @subcommand pin-images
	 */
	public function pin_images( $args, $assoc ) {
		global $wpdb;
		$dry  = ! empty( $assoc['dry-run'] );
		$undo = ! empty( $assoc['undo'] );
		$rows = $wpdb->get_results(
			"SELECT ID, post_status, post_content FROM {$wpdb->posts}
			WHERE post_type NOT IN ('revision', '" . TFP_INS_AD . "') AND post_status NOT IN ('trash', 'auto-draft', 'inherit')
			AND post_content LIKE '%wp:tfp/ad {%'",
			ARRAY_A
		);
		$posts    = 0;
		$blocks   = 0;
		$no_image = 0;
		$marked   = 0;
		foreach ( $rows as $row ) {
			$published = in_array( $row['post_status'], array( 'publish', 'private', 'future' ), true );
			$new       = tfp_ins_pin_ad_images( $row['post_content'], ( $undo || ! $published ) ? 0 : null );
			foreach ( tfp_ins_ad_blocks( $new ) as $block ) {
				$no_image += ( ! $undo && $published && ! $block[1] ) ? 1 : 0;
			}
			if ( ! $dry && 'future' !== $row['post_status'] ) {
				if ( $undo ) {
					delete_post_meta( $row['ID'], '_tfp_pinned_post' );
				} elseif ( $published && ! tfp_ins_post_was_published( (int) $row['ID'] ) ) {
					update_post_meta( $row['ID'], '_tfp_pinned_post', (int) $row['ID'] );
					$marked++;
				}
			}
			if ( $new === $row['post_content'] ) {
				continue;
			}
			$posts++;
			$blocks += abs( count( array_filter( array_column( tfp_ins_ad_blocks( $new ), 1 ) ) ) - count( array_filter( array_column( tfp_ins_ad_blocks( $row['post_content'] ), 1 ) ) ) );
			if ( ! $dry ) {
				$wpdb->update( $wpdb->posts, array( 'post_content' => $new ), array( 'ID' => $row['ID'] ) );
				clean_post_cache( $row['ID'] );
			}
		}
		tfp_ins_forget_placements();
		if ( $marked ) {
			WP_CLI::log( "Marked {$marked} published posts as published (their artwork stays fixed)." );
		}
		if ( $no_image ) {
			WP_CLI::warning( "{$no_image} Ad blocks are for ads with no image; they show nothing." );
		}
		WP_CLI::success( sprintf( '%s %d Ad blocks in %d of %d posts (%s).', $dry ? 'Would change' : 'Changed', $blocks, $posts, count( $rows ), $undo ? 'fixed images removed' : 'published posts fixed to the current image, others left to follow it' ) );
	}

	/**
	 * Gives the Ad blocks in posts the width AdSanity showed their ads at (its ad size, e.g.
	 * 1160x180 shows full width, 355x500 at 355px). Blocks whose ad had AdSanity's usual 430x400,
	 * or no AdSanity size, already show at the block's default width; blocks given a size in
	 * the editor are left alone. The content before is kept for --undo.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Count the blocks that would change without changing them.
	 *
	 * [--undo]
	 * : Put back the post content from before this command.
	 *
	 * @subcommand ad-sizes
	 */
	public function ad_sizes( $args, $assoc ) {
		global $wpdb;
		if ( ! empty( $assoc['undo'] ) ) {
			$rows = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_tfp_pre_sizes_content'", ARRAY_A );
			foreach ( $rows as $row ) {
				$wpdb->update( $wpdb->posts, array( 'post_content' => $row['meta_value'] ), array( 'ID' => $row['post_id'] ) );
				delete_post_meta( $row['post_id'], '_tfp_pre_sizes_content' );
				clean_post_cache( $row['post_id'] );
			}
			WP_CLI::success( sprintf( 'Put back %d posts.', count( $rows ) ) );
			return;
		}

		$dry    = ! empty( $assoc['dry-run'] );
		$widths = $this->adsanity_widths();
		$column = tfp_ins_column_width();
		$rows   = $wpdb->get_results(
			"SELECT ID, post_content FROM {$wpdb->posts}
			WHERE post_type NOT IN ('revision', '" . TFP_INS_AD . "') AND post_status NOT IN ('trash', 'auto-draft', 'inherit')
			AND post_content LIKE '%wp:tfp/ad {%'",
			ARRAY_A
		);
		$tally = array(
			'default' => 0,
			'unknown' => 0,
			'set'     => 0,
		);
		$sizes = array();
		$posts = 0;
		foreach ( $rows as $row ) {
			$new = preg_replace_callback(
				'#<!--\s+wp:tfp/ad\s+(\{.*?\})\s+/-->#s',
				function ( $m ) use ( $widths, $column, &$tally, &$sizes ) {
					$attrs = json_decode( $m[1], true );
					$id    = (int) ( $attrs['id'] ?? 0 );
					if ( ! is_array( $attrs ) || ! $id ) {
						return $m[0];
					}
					if ( array_key_exists( 'width', $attrs ) ) {
						$tally['set']++;
						return $m[0];
					}
					if ( empty( $widths[ $id ] ) ) {
						$tally['unknown']++;
						return $m[0];
					}
					$width = $widths[ $id ] >= $column ? 0 : $widths[ $id ];
					if ( TFP_INS_AD_WIDTH === $width ) {
						$tally['default']++;
						return $m[0];
					}
					$attrs['width'] = $width;
					$label          = $width ? $width . 'px' : 'full width';
					$sizes[ $label ] = ( $sizes[ $label ] ?? 0 ) + 1;
					return '<!-- wp:tfp/ad ' . serialize_block_attributes( $attrs ) . ' /-->';
				},
				$row['post_content']
			);
			if ( $new === $row['post_content'] ) {
				continue;
			}
			$posts++;
			if ( ! $dry ) {
				if ( '' === get_post_meta( $row['ID'], '_tfp_pre_sizes_content', true ) ) {
					update_post_meta( $row['ID'], '_tfp_pre_sizes_content', wp_slash( $row['post_content'] ) );
				}
				$wpdb->update( $wpdb->posts, array( 'post_content' => $new ), array( 'ID' => $row['ID'] ) );
				clean_post_cache( $row['ID'] );
			}
		}
		arsort( $sizes );
		foreach ( $sizes as $label => $n ) {
			WP_CLI::log( sprintf( '%5d blocks %s %s', $n, $dry ? 'would show at' : 'now show at', $label ) );
		}
		WP_CLI::log( sprintf( '%5d blocks at %dpx already (AdSanity 430 wide), %d with no AdSanity size (new ads: the default), %d sized in the editor already.', $tally['default'], TFP_INS_AD_WIDTH, $tally['unknown'], $tally['set'] ) );
		WP_CLI::success( sprintf( '%s %d of %d posts.', $dry ? 'Would change' : 'Changed', $posts, count( $rows ) ) );
	}

	/**
	 * Width AdSanity gave each imported ad (from its ad size, e.g. 430x400): [ TFP ad id => px ].
	 * When several AdSanity ads became one TFP ad, the widest counts.
	 */
	private function adsanity_widths() {
		global $wpdb;
		$map  = get_option( 'tfp_ins_adsanity_map', array() );
		$rows = $wpdb->get_results(
			"SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id
			WHERE p.post_type = 'ads' AND m.meta_key = '_size'",
			ARRAY_A
		);
		$out = array();
		foreach ( $rows as $row ) {
			$ad = (int) ( $map[ (int) $row['post_id'] ] ?? 0 );
			if ( $ad && preg_match( '/^(\d+)x\d+$/', trim( $row['meta_value'] ), $m ) ) {
				$out[ $ad ] = max( $out[ $ad ] ?? 0, (int) $m[1] );
			}
		}
		return $out;
	}

	/**
	 * Lists published posts with an Ad block and no sponsor, with the sponsor their
	 * ads suggest (the ads' advertiser). Changes nothing unless --apply is given.
	 *
	 * ## OPTIONS
	 *
	 * [--apply]
	 * : Set the suggested sponsor on the listed posts.
	 *
	 * [--only=<ids>]
	 * : Comma-separated post ids: list or apply only these.
	 *
	 * [--format=<format>]
	 * : table (default) or csv.
	 *
	 * @subcommand suggest-sponsors
	 */
	public function suggest_sponsors( $args, $assoc ) {
		global $wpdb;
		$only = isset( $assoc['only'] ) ? array_filter( array_map( 'absint', explode( ',', $assoc['only'] ) ) ) : array();
		$rows = $wpdb->get_results(
			"SELECT ID, post_title, post_date, post_content FROM {$wpdb->posts}
			WHERE post_type = 'post' AND post_status = 'publish' AND post_content LIKE '%wp:tfp/ad {%' ORDER BY post_date DESC",
			ARRAY_A
		);
		$out = array();
		foreach ( $rows as $row ) {
			if ( ( $only && ! in_array( (int) $row['ID'], $only, true ) ) || wp_get_object_terms( $row['ID'], TFP_INS_ADV, array( 'fields' => 'ids' ) ) ) {
				continue;
			}
			$sponsors = tfp_ins_suggested_sponsors( $row['post_content'] );
			if ( ! $sponsors ) {
				continue;
			}
			if ( ! empty( $assoc['apply'] ) ) {
				wp_set_object_terms( (int) $row['ID'], $sponsors, TFP_INS_ADV );
			}
			$out[] = array(
				'post'    => (int) $row['ID'],
				'date'    => substr( $row['post_date'], 0, 10 ),
				'title'   => html_entity_decode( $row['post_title'], ENT_QUOTES ),
				'sponsor' => implode( ', ', array_map( function ( $id ) { return html_entity_decode( get_term( $id )->name, ENT_QUOTES ); }, $sponsors ) ),
			);
		}
		if ( $out ) {
			WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $out, array( 'post', 'date', 'title', 'sponsor' ) );
		}
		WP_CLI::success( sprintf( '%s %d posts.', empty( $assoc['apply'] ) ? 'Suggested a sponsor for' : 'Set the sponsor on', count( $out ) ) );
	}

	/**
	 * Totals for a date range (default last 30 days).
	 *
	 * ## OPTIONS
	 *
	 * [--from=<date>]
	 * : Y-m-d
	 *
	 * [--to=<date>]
	 * : Y-m-d
	 */
	public function summary( $args, $assoc ) {
		global $wpdb;
		$to    = $assoc['to'] ?? wp_date( 'Y-m-d' );
		$from  = $assoc['from'] ?? wp_date( 'Y-m-d', strtotime( $to . ' -29 days' ) );
		$stats = tfp_ins_table( 'stats' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT CASE event WHEN 1 THEN 'page views' WHEN 2 THEN 'ad views' ELSE 'clicks' END AS event,
				CASE source WHEN 0 THEN 'insights' ELSE 'adsanity import' END AS source, SUM(hits) AS hits
				FROM {$stats} WHERE day BETWEEN %s AND %s GROUP BY event, source ORDER BY event, source",
				$from,
				$to
			),
			ARRAY_A
		);
		WP_CLI::log( "{$from} to {$to}" );
		if ( $rows ) {
			WP_CLI\Utils\format_items( 'table', $rows, array( 'event', 'source', 'hits' ) );
		} else {
			WP_CLI::log( 'Nothing recorded.' );
		}
	}

	/**
	 * Post ids that show each AdSanity ad: [adsanity id => [post ids, newest first]].
	 */
	private function adsanity_usage() {
		global $wpdb;
		$rows  = $wpdb->get_results(
			"SELECT ID, post_content FROM {$wpdb->posts}
			WHERE post_type NOT IN ('revision','ads') AND post_status NOT IN ('trash','auto-draft','inherit')
			AND (post_content LIKE '%wp:adsanity/%' OR post_content LIKE '%[adsanity%') ORDER BY post_date DESC",
			ARRAY_A
		);
		$usage = array();
		foreach ( $rows as $row ) {
			preg_match_all( '#wp:adsanity/single-ad \{"post_id":(\d+)#', $row['post_content'], $blocks );
			preg_match_all( '#\[adsanity\b[^\]]*\bid=["\']?(\d+)#', $row['post_content'], $codes );
			foreach ( array_unique( array_merge( $blocks[1], $codes[1] ) ) as $ad ) {
				$usage[ (int) $ad ][] = (int) $row['ID'];
			}
		}
		return $usage;
	}

	/**
	 * Fixes typing slips seen in AdSanity links: a doubled "https://https://" and spaces
	 * (or %20) inside the address.
	 */
	private function repair_url( $url ) {
		$url = trim( str_ireplace( '%20', ' ', $url ) );
		$url = preg_replace( '#^(?:https?://)+(https?://)#i', '$1', $url );
		return preg_replace( '/\s+/', '', $url );
	}

	/**
	 * "https://www.gunworks.co.nz/x" -> "gunworks.co.nz"; "https://facebook.com/Foo/about" -> "facebook.com/foo".
	 */
	private function advertiser_address( $url ) {
		$addr  = tfp_ins_normalise_address( $url );
		$parts = explode( '/', $addr );
		if ( in_array( $parts[0], self::SHARED_HOSTS, true ) && ! empty( $parts[1] ) ) {
			return $parts[0] . '/' . $parts[1];
		}
		return $parts[0];
	}

	private function advertiser_term( $domain ) {
		$existing = tfp_ins_advertiser_for_url( 'https://' . $domain );
		if ( $existing ) {
			return $existing;
		}
		$term = wp_insert_term( $domain, TFP_INS_ADV );
		if ( is_wp_error( $term ) ) {
			$found = get_term_by( 'name', $domain, TFP_INS_ADV );
			return $found ? $found->term_id : 0;
		}
		update_term_meta( $term['term_id'], 'tfp_domains', $domain );
		return $term['term_id'];
	}
}

WP_CLI::add_command( 'tfp-insights', 'TFP_Insights_CLI' );
