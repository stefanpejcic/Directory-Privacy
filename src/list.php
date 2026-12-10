// every protected folder of every domain, with its users (never the hashes)
$out = [];
foreach (glob(DP_STORE . '/*/dirs.json') ?: [] as $f) {
    $domain = basename(dirname($f));
    if (!preg_match('/^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?$/', $domain)) {
        continue;
    }
    foreach (dp_index_load($domain) as $id => $e) {
        $out[] = [
            'domain' => $domain,
            'id' => $id,
            'path' => $e['path'] ?? '',
            'docroot' => $e['docroot'] ?? '',
            'mode' => $e['mode'] ?? '',
            'created' => $e['created'] ?? '',
            'users' => array_keys(dp_users_load($domain, $id)),
        ];
    }
}
usort($out, fn($a, $b) => [$a['domain'], $a['path']] <=> [$b['domain'], $b['path']]);
dp_ok(['dirs' => $out]);
