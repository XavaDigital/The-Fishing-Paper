<?php
// Loads adsanity-export.json (from the live site) into the local test site, keeping ids.
global $wpdb;
$d = json_decode(file_get_contents(ABSPATH . 'adsanity-export.json'), true);
foreach (['ads','posts','att'] as $k) foreach ($d[$k] as $row) { $wpdb->replace($wpdb->posts, $row); }
$wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE post_id IN (" . implode(',', array_map('intval', array_unique(array_column(array_merge($d['meta'],$d['attmeta']), 'post_id')))) . ")");
foreach (array_merge($d['meta'], $d['attmeta']) as $m) { $wpdb->insert($wpdb->postmeta, $m); }
foreach ($d['terms'] as $t) {
  $term = $wpdb->get_row($wpdb->prepare("SELECT tt.term_taxonomy_id FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id=t.term_id WHERE t.slug=%s AND tt.taxonomy='ad-group'", $t['slug']));
  if (!$term) { $wpdb->insert($wpdb->terms, ['name'=>$t['name'],'slug'=>$t['slug']]); $wpdb->insert($wpdb->term_taxonomy, ['term_id'=>$wpdb->insert_id,'taxonomy'=>'ad-group','description'=>'']); $ttid = $wpdb->insert_id; } else { $ttid = $term->term_taxonomy_id; }
  $wpdb->replace($wpdb->term_relationships, ['object_id'=>$t['object_id'],'term_taxonomy_id'=>$ttid]);
}
update_option('timezone_string', $d['tz']);
wp_cache_flush();
echo "loaded ads ".count($d['ads']).", posts ".count($d['posts']).", attachments ".count($d['att'])."\n";
