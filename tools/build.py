#!/usr/bin/env python3
"""Writes actions.json from src/*.php.

Plugin actions run without a shell, so the PHP code goes into the action as
`php -r <code>` with the params as arguments after it. Edit the files in src/,
then run: python3 tools/build.py
"""
import json
import re
import pathlib

ROOT = pathlib.Path(__file__).resolve().parent.parent
SRC = ROOT / "src"

DOMAIN = r"[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?"
ID = r"[a-f0-9]{12}"
DOCROOT = r"/var/www/html(/[A-Za-z0-9_][A-Za-z0-9_.-]*)+"
PATH = r"([A-Za-z0-9_][A-Za-z0-9_.-]*(/[A-Za-z0-9_][A-Za-z0-9_.-]*)*)?"
USER = r"[A-Za-z0-9_][A-Za-z0-9._@-]{0,63}"
PASSWORD = r"[\x20-\x7e]{8,128}"
# the folder as an nginx regex, dots written as [.]
URLRE = r"(/[A-Za-z0-9_]([A-Za-z0-9_-]|\[\.\])*)*"

NGINX_VHOST = "/etc/nginx/conf.d/{domain}.conf"
HTTPD_VHOST = "/etc/httpd/conf.d/{domain}.conf"
TAG = "# openpanel-dirprivacy"
SKELETON = (
    "    set $dirprivacy_realm off; set $dirprivacy_file /dev/null; "
    "auth_basic $dirprivacy_realm; auth_basic_user_file $dirprivacy_file; " + TAG
)
NGINX_DIR = (
    '    if ($uri ~ "^{urlre}(/|$)") { set $dirprivacy_realm "Restricted area"; '
    "set $dirprivacy_file /var/www/html/.htpasswds/{domain}/.ht_{id}; } " + TAG + " {id}"
)


def php(name, params, timeout=20):
    code = (SRC / "common.php").read_text() + "\n" + (SRC / f"{name}.php").read_text()
    return {
        "service": "{php}",
        "command": ["php", "-r", code, "--"] + ["{%s}" % p for p in params],
        "params": {p: PATTERNS[p] for p in params},
        "timeout": timeout,
    }


def web(command, params=(), timeout=20):
    return {
        "service": "{webserver}",
        "command": command,
        "params": {p: PATTERNS[p] for p in params},
        "timeout": timeout,
    }


PATTERNS = {
    "domain": DOMAIN,
    "id": ID,
    "docroot": DOCROOT,
    "path": PATH,
    "mode": "(htaccess|nginx)",
    "user": USER,
    "password": PASSWORD,
    # empty for an existing folder that's only applied again
    "user_opt": "(" + USER + ")?",
    "password_opt": "(" + PASSWORD + ")?",
    "urlre": URLRE,
}

actions = {
    # which web server: the folder that exists tells nginx/openresty, apache/litespeed or openlitespeed
    "detect": web(["ls", "-1", "/etc/nginx/conf.d", "/etc/httpd/conf.d", "/usr/local/lsws/conf/vhosts"], timeout=10),
    "docroot_nginx": web(["grep", "-m1", "-E", r"^[[:space:]]*root[[:space:]]", NGINX_VHOST], ["domain"], 10),
    "docroot_httpd": web(["grep", "-m1", "-E", r"^[[:space:]]*DocumentRoot[[:space:]]", HTTPD_VHOST], ["domain"], 10),
    "list": php("list", []),
    "dirs": php("dirs", ["docroot", "path"]),
    "protect": php("protect", ["domain", "docroot", "path", "mode", "user_opt", "password_opt"]),
    "unprotect": php("unprotect", ["domain", "id"]),
    "user_set": php("user_set", ["domain", "id", "user", "password"]),
    "user_delete": php("user_delete", ["domain", "id", "user"]),
    # nginx: our lines sit right after each server_name line of the domain's vhost, every one ends with the tag
    "nginx_reset": web(["sed", "-i", "-e", "/" + TAG + "/d",
                        "-e", r"/^[[:space:]]*server_name[[:space:]]/a" + "\\" + SKELETON, NGINX_VHOST], ["domain"]),
    "nginx_dir": web(["sed", "-i", "/" + TAG + "$/a" + "\\" + NGINX_DIR, NGINX_VHOST], ["domain", "id", "urlre"]),
    "nginx_clear": web(["sed", "-i", "/" + TAG + "/d", NGINX_VHOST], ["domain"]),
    "nginx_count": web(["grep", "-c", TAG + " ", NGINX_VHOST], ["domain"], 10),
    "nginx_test": web(["nginx", "-t"], timeout=30),
    "nginx_reload": web(["nginx", "-s", "reload"], timeout=30),
}

placeholder = re.compile(r"\{([a-z0-9_]+)\}")
for name, a in actions.items():
    for arg in a["command"]:
        for m in placeholder.findall(arg):
            if m != "username" and m not in a["params"]:
                raise SystemExit(f"{name}: {{{m}}} in the command has no param, the panel would skip the plugin")

(ROOT / "actions.json").write_text(json.dumps(actions, indent=2) + "\n")
print("wrote actions.json with", len(actions), "actions")
