<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/reusable.php';
require_once __DIR__ . '/../../includes/settings_global.php';
$url='/diy/ebook-guides/'; $parent_url='/diy';
$title='CfCbazar eBook & digital guide catalog (SKU)';
$template='Generic'; $meta_title=$title;
$meta_desc='On-site product cards for CfCbazar digital guides and eBooks.';
$full_url=build_full_url($url); setReturnUrl($url);
enforce_https(); checkSystemFlags(); if(bootstrap()!==0){exit(1);} 
trackVisit(slug:$url,parentUrl:$parent_url,title:$title,template:$template,metaTitle:$meta_title,metaDesc:$meta_desc);
render_header($title,$meta_desc);
$root=realpath(__DIR__.'/../..')?:dirname(__DIR__,2);
$map=json_decode((string)@file_get_contents($root.'/assets/files/sku_map.json'),true)?:[];
$links=json_decode((string)@file_get_contents(__DIR__.'/sku_ebay.json'),true)?:[];
$ebay=$links['ebay']??[]; $folders=$links['folders']??[];
$h=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$rows=[]; foreach($map as $sku=>$item){ if($sku==='DEFAULT'||!is_array($item))continue; $rows[]=['sku'=>(string)$sku,'name'=>(string)($item['name']??$sku)]; }
usort($rows,fn($a,$b)=>strcasecmp($a['name'],$b['name']));
echo '<main class="content"><div class="container"><h1>eBook &amp; digital guide catalog</h1><ul>';
foreach($rows as $row){ $sku=$row['sku']; $folder=$folders[$sku]??('sku-'.$sku); $href='/diy/'.rawurlencode($folder).'/'; $shop=$ebay[$sku]??'';
  echo '<li><a href="'.$h($href).'">'.$h($row['name']).'</a> <span class="muted">SKU '.$h($sku).'</span>';
  if($shop!=='') echo ' · <a href="'.$h($shop).'" target="_blank" rel="noopener">eBay</a>';
  echo '</li>';
}
echo '</ul><p><a href="/diy/">DIY catalog</a></p></div></main>';
cfc_footer('https://github.com/ArakelTheDragon/CfCbazar_WebDev','Source');
include_footer(); close_database();
