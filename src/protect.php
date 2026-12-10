// protects a folder, or applies an existing protection again (after a web server or document root change)
// argv: domain, docroot, path, mode (htaccess|nginx), user, password; user and password may be empty for an existing folder
$domain = dp_domain($argv[1] ?? '');
$docroot = dp_docroot($argv[2] ?? '');
$path = dp_path($argv[3] ?? '');
$mode = $argv[4] ?? '';
if ($mode !== 'htaccess' && $mode !== 'nginx') {
    dp_fail('Unsupported web server.');
}
$user = $argv[5] ?? '';
$pass = $argv[6] ?? '';

dp_target($docroot, $path);
$id = dp_id($domain, $path);
$index = dp_index_load($domain);
$old = $index[$id] ?? null;
$users = dp_users_load($domain, $id);

if ($user !== '' || $pass !== '') {
    $users[dp_user($user)] = dp_password($pass);
}
if (!$users) {
    dp_fail('Add a username and password for the first user.');
}

// the old .htaccess block goes when the folder moved or the site isn't on an .htaccess web server anymore
if ($old && ($old['mode'] ?? '') === 'htaccess' && (($old['docroot'] ?? '') !== $docroot || $mode !== 'htaccess')) {
    dp_htaccess($old['docroot'], $path, $domain, $id, false);
}

$index[$id] = [
    'path' => $path,
    'docroot' => $docroot,
    'mode' => $mode,
    'created' => $old['created'] ?? gmdate('Y-m-d H:i'),
];
dp_index_save($domain, $index);
dp_users_save($domain, $id, $users);
if ($mode === 'htaccess') {
    dp_htaccess($docroot, $path, $domain, $id, true);
}
dp_ok(['id' => $id, 'domain' => $domain, 'path' => $path, 'mode' => $mode, 'created' => !$old]);
