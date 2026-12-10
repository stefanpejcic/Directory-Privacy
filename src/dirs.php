// subfolders of a folder in the domain's document root, for the folder picker
// argv: docroot, path
$docroot = dp_docroot($argv[1] ?? '');
$path = dp_path($argv[2] ?? '');
$dir = dp_target($docroot, $path);
$visible = fn($parent, $n) => $n[0] !== '.' && is_dir($parent . '/' . $n) && !is_link($parent . '/' . $n)
    && preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.-]*$/', $n);
$out = [];
foreach (scandir($dir) ?: [] as $n) {
    if (!$visible($dir, $n)) {
        continue;
    }
    $sub = false;
    foreach (scandir($dir . '/' . $n) ?: [] as $m) {
        if ($visible($dir . '/' . $n, $m)) {
            $sub = true;
            break;
        }
    }
    $out[] = ['name' => $n, 'has_sub' => $sub];
    if (count($out) >= 1000) {
        break;
    }
}
usort($out, fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
dp_ok(['path' => $path, 'dirs' => $out]);
