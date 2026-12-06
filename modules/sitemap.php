<?php
/** Public XML sitemap generated from guest-accessible public modules. */
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();
require_once __DIR__.'/../lib/v094_compat.php';
require_once __DIR__.'/../lib/site_runtime.php';
cms_maintenance_guard();
require_once __DIR__.'/../lib/public_registration.php';

try {
    // Use the configured canonical HTTPS URL; never build sitemap links from an untrusted Host header.
    $base=public_reg_base_url();
} catch(Throwable $error) {
    error_log('Sitemap canonical URL is not configured: '.$error->getMessage());
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Sitemap unavailable: configure the HTTPS website URL in System Settings.');
}

$locations=[$base.'/'];
foreach(menu_registry('public') as $slug=>$item) {
    if($slug==='home'||!empty($item['is_group'])||!in_array('guest',$item['roles'],true)) continue;
    $locations[]=$base.'/modules/'.$slug.'.php';
}
$locations=array_values(array_unique($locations));
$xml='<?xml version="1.0" encoding="UTF-8"?>'."\n";
$xml.='<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
foreach($locations as $location) {
    $xml.="  <url><loc>".htmlspecialchars($location,ENT_XML1|ENT_COMPAT,'UTF-8')."</loc></url>\n";
}
$xml.="</urlset>\n";
http_response_code(200);
header('Content-Type: application/xml; charset=UTF-8');
header('Cache-Control: public, max-age=3600');
echo $xml;