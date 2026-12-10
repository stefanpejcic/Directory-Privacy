// adds a user to a protected folder, or sets a new password for one it has
// argv: domain, id, user, password
$domain = dp_domain($argv[1] ?? '');
$id = $argv[2] ?? '';
if (!isset(dp_index_load($domain)[$id])) {
    dp_fail('This folder is not protected.');
}
$user = dp_user($argv[3] ?? '');
$users = dp_users_load($domain, $id);
$existed = isset($users[$user]);
$users[$user] = dp_password($argv[4] ?? '');
dp_users_save($domain, $id, $users);
dp_ok(['user' => $user, 'updated' => $existed]);
