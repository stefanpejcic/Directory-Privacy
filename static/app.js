// Directory Privacy: every change goes through the plugin's actions, the panel checks the user, the plan and each param first
const DP_DOMAIN_RE = /^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?$/;
const DP_PATH_RE = /^([A-Za-z0-9_][A-Za-z0-9_.-]*(\/[A-Za-z0-9_][A-Za-z0-9_.-]*)*)?$/;
const DP_USER_RE = /^[A-Za-z0-9_][A-Za-z0-9._@-]{0,63}$/;
const DP_PASSWORD_RE = /^[\x20-\x7e]{8,128}$/;

function dirPrivacy(actionBase) {
  return {
    loading: true,
    busy: false,
    server: '',          // nginx, htaccess, ols, or '' when unknown
    serverLabel: '',
    domains: [],
    dirs: [],
    applied: {},         // nginx only: domain -> how many folders its vhost has
    message: '',
    error: '',
    form: { domain: '', path: '', user: '', password: '' },
    edit: { id: '', user: '', password: '' },
    docroots: {},        // domain -> document root, read from its vhost once
    picker: { docroot: '', dirs: [], loading: false, manual: false, error: '' },

    async run(action, params) {
      const resp = await fetch(actionBase + action, {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf_token, 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams(params || {}),
      });
      const data = await resp.json().catch(() => ({ ok: false, error: 'Unexpected response (' + resp.status + ')' }));
      if (!resp.ok && !data.error) data.error = 'Request failed (' + resp.status + ')';
      return data;
    },

    // the action's own error, or what the command printed when it failed
    failure(data) {
      return (data.error || '') + (data.output ? (data.error ? '\n' : '') + data.output.trim() : '') || 'The command failed.';
    },

    async must(action, params) {
      const data = await this.run(action, params);
      if (!data.ok) throw new Error(this.failure(data));
      return data;
    },

    async init() {
      try {
        await this.detect();
        await this.load();
        this.$watch('form.domain', d => this.openDomain(d));
        if (this.form.domain) this.openDomain(this.form.domain);
      } catch (e) {
        this.error = e.message;
      }
      this.loading = false;
    },

    async detect() {
      const data = await this.run('detect');
      if (data.error && !data.output) throw new Error(data.error);
      // ls prints "folder:" before the files of each folder that exists
      let current = '';
      const files = {};
      for (const line of (data.output || '').split('\n')) {
        const header = line.match(/^(\/\S+):$/);
        if (header) { current = header[1]; files[current] = []; continue; }
        if (current && line.trim()) files[current].push(line.trim());
      }
      let dir = '';
      if (files['/etc/nginx/conf.d']) { this.server = 'nginx'; this.serverLabel = 'Nginx / OpenResty'; dir = '/etc/nginx/conf.d'; }
      else if (files['/etc/httpd/conf.d']) { this.server = 'htaccess'; this.serverLabel = 'Apache / LiteSpeed'; dir = '/etc/httpd/conf.d'; }
      else if (files['/usr/local/lsws/conf/vhosts']) { this.server = 'ols'; this.serverLabel = 'OpenLiteSpeed'; }
      else throw new Error('Could not tell which web server this account uses. Is the web server running?');
      this.domains = dir ? files[dir]
        .filter(f => f.endsWith('.conf'))
        .map(f => f.slice(0, -5))
        .filter(d => d.includes('.') && DP_DOMAIN_RE.test(d))
        .sort() : [];
      if (!this.form.domain && this.domains.length) this.form.domain = this.domains[0];
    },

    async load() {
      const data = await this.must('list');
      this.dirs = (data.json && data.json.dirs) || [];
      if (this.server === 'nginx') {
        const applied = {};
        for (const domain of [...new Set(this.dirs.filter(d => d.mode === 'nginx').map(d => d.domain))]) {
          const c = await this.run('nginx_count', { domain });
          applied[domain] = parseInt((c.output || '').trim(), 10) || 0;
        }
        this.applied = applied;
      }
    },

    // why a folder isn't protected right now, '' when it is
    problem(dir) {
      if (this.server === 'ols') return 'OpenLiteSpeed doesn\'t read these settings, the folder is not protected.';
      if (dir.mode !== this.server) return 'This folder was set up for another web server. Apply it again to protect it with ' + this.serverLabel + '.';
      if (dir.mode === 'nginx' && !this.applied[dir.domain]) return 'The protection is missing from the domain\'s virtual host file, it may have been rewritten. Apply it again.';
      return '';
    },

    async docroot(domain) {
      if (this.docroots[domain]) return this.docroots[domain];
      const action = this.server === 'nginx' ? 'docroot_nginx' : 'docroot_httpd';
      const data = await this.run(action, { domain });
      const m = (data.output || '').match(/^\s*(?:root|DocumentRoot)\s+"?([^";\s]+)"?/m);
      if (!m) throw new Error('Could not read the document root of ' + domain + ' from its virtual host file.');
      return (this.docroots[domain] = m[1].replace(/\/+$/, ''));
    },

    // folder picker: the folder you're in is the one that gets protected
    async openDomain(domain) {
      this.form.path = '';
      this.picker.dirs = [];
      this.picker.error = '';
      this.picker.loading = true;
      try {
        this.picker.docroot = await this.docroot(domain);
      } catch (e) {
        this.picker.loading = false;
        this.picker.docroot = '';
        this.picker.error = e.message;
        this.picker.manual = true;
        return;
      }
      if (!this.picker.manual) await this.browse('');
    },

    async browse(path) {
      const domain = this.form.domain;
      this.form.path = path;
      this.picker.loading = true;
      this.picker.error = '';
      const data = await this.run('dirs', { docroot: this.picker.docroot, path });
      // the domain or folder changed while this was loading
      if (domain !== this.form.domain || path !== this.form.path) return;
      this.picker.loading = false;
      if (!data.ok) {
        this.picker.dirs = [];
        this.picker.error = this.failure(data);
        return;
      }
      this.picker.dirs = data.json.dirs || [];
    },

    toggleManual() {
      this.picker.manual = !this.picker.manual;
      if (this.picker.manual) return;
      const path = this.form.path.trim().replace(/^\/+|\/+$/g, '');
      this.browse(DP_PATH_RE.test(path) ? path : '');
    },

    crumbs() {
      const parts = this.form.path ? this.form.path.split('/') : [];
      return parts.map((name, i) => ({ name, path: parts.slice(0, i + 1).join('/') }));
    },

    child(name) {
      return (this.form.path ? this.form.path + '/' : '') + name;
    },

    up() {
      return this.form.path.split('/').slice(0, -1).join('/');
    },

    isProtected(domain, path) {
      return this.dirs.some(d => d.domain === domain && d.path === path);
    },

    urlre(path) {
      return path === '' ? '' : '/' + path.split('/').map(s => s.replace(/\./g, '[.]')).join('/');
    },

    // writes the protected folders of one domain into its nginx vhost, takes them out again if nginx -t fails
    async syncNginx(domain) {
      const dirs = this.dirs.filter(d => d.domain === domain && d.mode === 'nginx');
      if (!dirs.length) {
        await this.must('nginx_clear', { domain });
      } else {
        await this.must('nginx_reset', { domain });
        for (const d of dirs) await this.must('nginx_dir', { domain, id: d.id, urlre: this.urlre(d.path) });
      }
      const test = await this.run('nginx_test');
      if (!test.ok) {
        await this.run('nginx_clear', { domain });
        await this.run('nginx_reload');
        throw new Error('Nginx refused the new configuration, so the protection was taken out of ' + domain + ' again:\n' + this.failure(test));
      }
      await this.must('nginx_reload');
    },

    async step(fn, done) {
      if (this.busy) return;
      this.busy = true;
      this.message = '';
      this.error = '';
      try {
        await fn();
        this.message = done;
      } catch (e) {
        this.error = e.message;
      }
      try { await this.load(); } catch (e) { this.error = this.error || e.message; }
      this.busy = false;
    },

    generate(target) {
      const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
      const bytes = crypto.getRandomValues(new Uint8Array(18));
      target.password = Array.from(bytes, b => chars[b % chars.length]).join('');
      target.show = true;
    },

    async protect() {
      const f = this.form;
      f.path = f.path.trim().replace(/^\/+|\/+$/g, '');
      if (!f.domain) return (this.error = 'Pick a domain.');
      if (!DP_PATH_RE.test(f.path)) return (this.error = 'Folder names can have letters, digits, . _ and -, and can\'t start with a dot.');
      if (!DP_USER_RE.test(f.user)) return (this.error = 'Usernames can have letters, digits, . _ @ and -, at most 64 characters.');
      if (!DP_PASSWORD_RE.test(f.password) || f.password.startsWith('-')) return (this.error = 'The password needs 8 to 128 characters and can\'t start with -.');
      const where = f.domain + '/' + f.path;
      await this.step(async () => {
        const docroot = await this.docroot(f.domain);
        await this.must('protect', { domain: f.domain, docroot, path: f.path, mode: this.server, user_opt: f.user, password_opt: f.password });
        if (this.server === 'nginx') {
          await this.load();
          await this.syncNginx(f.domain);
        }
        f.user = ''; f.password = ''; f.show = false;
      }, where + ' is now password protected.');
    },

    async reapply(dir) {
      await this.step(async () => {
        const docroot = await this.docroot(dir.domain);
        await this.must('protect', { domain: dir.domain, docroot, path: dir.path, mode: this.server, user_opt: '', password_opt: '' });
        await this.load();
        if (this.server === 'nginx') await this.syncNginx(dir.domain);
      }, dir.domain + '/' + dir.path + ' is protected again.');
    },

    async unprotect(dir) {
      if (!confirm('Remove the password protection from ' + dir.domain + '/' + dir.path + '? Anyone will be able to open it.')) return;
      await this.step(async () => {
        await this.must('unprotect', { domain: dir.domain, id: dir.id });
        if (dir.mode === 'nginx' && this.server === 'nginx') {
          await this.load();
          await this.syncNginx(dir.domain);
        }
      }, 'Removed the protection from ' + dir.domain + '/' + dir.path + '.');
    },

    openEdit(dir, user) {
      this.edit = { id: dir.id, user: user || '', password: '', fixed: !!user, show: false };
    },

    async saveUser(dir) {
      const e = this.edit;
      if (!DP_USER_RE.test(e.user)) return (this.error = 'Usernames can have letters, digits, . _ @ and -, at most 64 characters.');
      if (!DP_PASSWORD_RE.test(e.password) || e.password.startsWith('-')) return (this.error = 'The password needs 8 to 128 characters and can\'t start with -.');
      const updating = dir.users.includes(e.user);
      await this.step(async () => {
        await this.must('user_set', { domain: dir.domain, id: dir.id, user: e.user, password: e.password });
        this.edit = { id: '', user: '', password: '' };
      }, updating ? 'Changed the password of ' + e.user + '.' : 'Added ' + e.user + ' to ' + dir.domain + '/' + dir.path + '.');
    },

    async deleteUser(dir, user) {
      if (!confirm('Remove ' + user + ' from ' + dir.domain + '/' + dir.path + '?')) return;
      await this.step(() => this.must('user_delete', { domain: dir.domain, id: dir.id, user }), 'Removed ' + user + '.');
    },
  };
}
