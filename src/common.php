// shared by every PHP action, tools/build.py puts it in front of each one
// runs as php -r in the user's PHP container, $argv holds the params from actions.json in order

const DP_ROOT = '/var/www/html';
const DP_STORE = '/var/www/html/.htpasswds';
const DP_BEGIN = '# BEGIN OpenPanel Directory Privacy';
const DP_END = '# END OpenPanel Directory Privacy';

function dp_fail($msg) {
    fwrite(STDOUT, $msg . "\n");
    exit(1);
}

function dp_ok($data) {
    echo json_encode($data, JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
}

function dp_domain($d) {
    if (!preg_match('/^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?$/', $d) || strpos($d, '..') !== false) {
        dp_fail('Invalid domain.');
    }
    return $d;
}

// folder inside the document root, '' is the whole site, no hidden folders and no ..
function dp_path($p) {
    $p = trim($p, '/');
    if ($p !== '' && (strlen($p) > 255 || !preg_match('#^[A-Za-z0-9_][A-Za-z0-9_.-]*(/[A-Za-z0-9_][A-Za-z0-9_.-]*)*$#', $p))) {
        dp_fail('Invalid folder name.');
    }
    return $p;
}

function dp_docroot($r) {
    $r = rtrim($r, '/');
    if (!preg_match('#^/var/www/html(/[A-Za-z0-9_][A-Za-z0-9_.-]*)+$#', $r)) {
        dp_fail('The document root of this domain is not under /var/www/html.');
    }
    return $r;
}

function dp_user($u) {
    if (!preg_match('/^[A-Za-z0-9_][A-Za-z0-9._@-]{0,63}$/', $u)) {
        dp_fail('Invalid username: use letters, digits, . _ @ - and at most 64 characters.');
    }
    return $u;
}

function dp_password($p) {
    if (!preg_match('/^[\x20-\x7e]{8,128}$/', $p)) {
        dp_fail('The password needs 8 to 128 characters (letters, digits, spaces and symbols).');
    }
    return password_hash($p, PASSWORD_BCRYPT);
}

function dp_id($domain, $path) {
    return substr(sha1($domain . '|' . $path), 0, 12);
}

function dp_store($domain) {
    return DP_STORE . '/' . $domain;
}

function dp_userfile($domain, $id) {
    return dp_store($domain) . '/.ht_' . $id;
}

function dp_index_load($domain) {
    $f = dp_store($domain) . '/dirs.json';
    if (!is_file($f)) {
        return [];
    }
    $j = json_decode((string) file_get_contents($f), true);
    return is_array($j) ? $j : [];
}

// writes a file through a temp file and rename, never through a symlink someone put there
function dp_write($file, $content) {
    if (is_link($file)) {
        dp_fail('Refusing to write ' . $file . ': it is a symlink.');
    }
    $tmp = $file . '.tmp' . getmypid();
    if (file_put_contents($tmp, $content) === false || !chmod($tmp, 0644) || !rename($tmp, $file)) {
        @unlink($tmp);
        dp_fail('Could not write ' . $file . '.');
    }
}

function dp_index_save($domain, $index) {
    $dir = dp_store($domain);
    if (!$index) {
        @unlink($dir . '/dirs.json');
        @rmdir($dir);
        return;
    }
    if (is_link(DP_STORE) || is_link($dir)) {
        dp_fail('Refusing to use ' . $dir . ': it is a symlink.');
    }
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        dp_fail('Could not create ' . $dir . '.');
    }
    ksort($index);
    dp_write($dir . '/dirs.json', json_encode($index, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
}

function dp_users_load($domain, $id) {
    $f = dp_userfile($domain, $id);
    $users = [];
    if (is_file($f)) {
        foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $users[$parts[0]] = $parts[1];
            }
        }
    }
    return $users;
}

function dp_users_save($domain, $id, $users) {
    $lines = '';
    foreach ($users as $u => $hash) {
        $lines .= $u . ':' . $hash . "\n";
    }
    dp_write(dp_userfile($domain, $id), $lines);
}

// the real folder, it has to exist and stay inside the document root
function dp_target($docroot, $path) {
    $base = realpath($docroot);
    if ($base === false || strpos($base . '/', DP_ROOT . '/') !== 0) {
        dp_fail('The document root ' . $docroot . ' does not exist.');
    }
    $dir = realpath($docroot . ($path === '' ? '' : '/' . $path));
    if ($dir === false || !is_dir($dir)) {
        dp_fail('The folder /' . $path . ' does not exist in ' . $docroot . '.');
    }
    if ($dir !== $base && strpos($dir . '/', $base . '/') !== 0) {
        dp_fail('The folder /' . $path . ' points outside the document root.');
    }
    return $dir;
}

function dp_htaccess_strip($content) {
    return preg_replace('/' . preg_quote(DP_BEGIN, '/') . '.*?' . preg_quote(DP_END, '/') . '\R*/s', '', $content);
}

// adds or removes our block at the top of the folder's .htaccess, the rest of the file stays as it was
function dp_htaccess($docroot, $path, $domain, $id, $add) {
    $base = realpath($docroot);
    $dir = $base === false ? false : realpath($docroot . ($path === '' ? '' : '/' . $path));
    if ($dir === false || !is_dir($dir) || ($dir !== $base && strpos($dir . '/', $base . '/') !== 0)) {
        if ($add) {
            dp_target($docroot, $path);
        }
        return;
    }
    $file = $dir . '/.htaccess';
    $old = is_file($file) ? (string) file_get_contents($file) : '';
    $rest = dp_htaccess_strip($old);
    if ($add) {
        $block = DP_BEGIN . "\n"
            . "AuthType Basic\n"
            . "AuthName \"Restricted area\"\n"
            . 'AuthUserFile ' . dp_userfile($domain, $id) . "\n"
            . "Require valid-user\n"
            . DP_END . "\n";
        $new = $block . ($rest === '' ? '' : "\n" . ltrim($rest, "\r\n"));
    } else {
        $new = $rest;
    }
    if ($new === $old) {
        return;
    }
    if (trim($new) === '') {
        if (is_link($file)) {
            dp_fail('Refusing to change ' . $file . ': it is a symlink.');
        }
        @unlink($file);
        return;
    }
    dp_write($file, $new);
}
