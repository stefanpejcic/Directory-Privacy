// removes a user from a protected folder, never the last one
// argv: domain, id, user
$domain = dp_domain($argv[1] ?? '');
$id = $argv[2] ?? '';
if (!isset(dp_index_load($domain)[$id])) {
    dp_fail('This folder is not protected.');
}
$user = dp_user($argv[3] ?? '');
$users = dp_users_load($domain, $id);
if (!isset($users[$user])) {
    dp_fail('No such user.');
}
if (count($users) === 1) {
    dp_fail('This is the only user of the folder. Remove the protection instead.');
}
unset($users[$user]);
dp_users_save($domain, $id, $users);
dp_ok(['deleted' => $user]);
