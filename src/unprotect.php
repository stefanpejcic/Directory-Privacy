// removes a folder's protection: its .htaccess block, its users file and its entry
// argv: domain, id
$domain = dp_domain($argv[1] ?? '');
$id = $argv[2] ?? '';
$index = dp_index_load($domain);
if (!isset($index[$id])) {
    dp_fail('This folder is not protected.');
}
$e = $index[$id];
if (($e['mode'] ?? '') === 'htaccess' && !empty($e['docroot'])) {
    dp_htaccess(dp_docroot($e['docroot']), dp_path($e['path'] ?? ''), $domain, $id, false);
}
$f = dp_userfile($domain, $id);
if (is_file($f) || is_link($f)) {
    unlink($f);
}
unset($index[$id]);
dp_index_save($domain, $index);
dp_ok(['removed' => $id, 'domain' => $domain, 'mode' => $e['mode'] ?? '']);
