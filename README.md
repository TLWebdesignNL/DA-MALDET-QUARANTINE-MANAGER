# DA Maldet Quarantine Manager

A DirectAdmin plugin to review the files that [maldet (Linux Malware Detect)](https://www.rfxn.com/projects/linux-malware-detect/)
moved to quarantine and to put false positives back, from the admin panel instead of the shell.

---

## What it does

**Quarantine:** every quarantined file with the account, the original path, the signature that matched, the size and
when it was quarantined.

**Review & restore:** per file, the details maldet recorded, the file type (libmagic) and a list of checks. When every
check passes you can restore the file. It goes back to its original path with its original permissions and
modification time.

**Exceptions:** a restored file gets an exception in `/usr/local/maldetect/ignore_paths` for exactly that path,
because maldet quarantines it again otherwise. Its realtime monitor sees the file appear, and its daily scan sees a new
ctime. The exception is on by default and optional per restore. The Exceptions tab lists the lines this plugin added,
with a button to remove one. Lines that were added by hand or by provisioning are shown but cannot be changed here.

**Log:** every restore, refusal and removed exception, with the DirectAdmin admin who did it.

The plugin is for admins only. A reseller or user who could undo a quarantine could restore their own webshell.

---

## Checks before a restore

A file can only be restored from the panel when all of these hold. Otherwise restore it by hand after reviewing it.

- maldet left a usable `.info` record for the file.
- The original path is a plain absolute path (no `..`, no `//`, no control characters).
- The recorded owner is a DirectAdmin account.
- The file came from inside that account's home directory.
- The directory still exists, its path contains no symlinks, and the account owns it.
- Nothing exists at the original path yet.
- The quarantined file still matches the hash maldet recorded.

---

## Security model

- The admin pages run as `diradmin`. Everything that needs root goes through one helper,
  `/usr/local/sbin/da-maldet-quarantine`. diradmin may run only that helper as root, through one sudoers rule.
- The helper is a root-owned copy **outside** the plugin directory. diradmin owns the plugin directory, so a helper
  inside it could be edited. The helper validates every argument itself.
- Files are identified by a hash of their quarantine name, never by a path from the browser.
- The restored file is written **as the account owner** (`runuser`), with `noclobber`. Even if a symlink appears in the
  account's directories between the check and the write, the write can never land anywhere that account could not
  write to anyway.
- The exception is added before the file is written. If the write fails, the exception is rolled back and the file
  stays in quarantine.
- Every form carries a token bound to the action, the file and the logged-in admin, valid for 30 minutes (CSRF).
- The file type is determined by libmagic running as `nobody`, because the file is hostile input.

---

## Requirements

- DirectAdmin with CustomBuild PHP (`/usr/local/bin/php`, PHP 7.4 or later; the helper runs it with `-n`, so the
  server's `disable_functions` do not apply to it).
- maldet in `/usr/local/maldetect`. Developed against maldet 2.0.1; older 1.x session files are read for signatures.
- `sudo` and `runuser` (util-linux).
- Tested on AlmaLinux 9 and 10.

---

## Look

The pages use DirectAdmin's own Evolution style: inside the panel they borrow the panel's stylesheets and theme
colours, so tables, buttons and notices look like the panel's own pages, follow the reseller's colours and switch with
dark mode. Nothing is loaded from a CDN. The skin class names live in one place (`MQM_UI` in `exec/functions.php`);
when a DirectAdmin update renames one, fix it there. Opened outside the panel, the pages fall back to a plain style.

---

## Installation

1. Go to **Admin Panel → Plugin Manager → Add plugin**.
2. Use the URL
   `https://raw.githubusercontent.com/TLWebdesignNL/DA-MALDET-QUARANTINE-MANAGER/refs/heads/main/da_maldet_quarantine_manager.tar.gz`
   or upload the tarball from the latest release.
3. Click **Install**. The page is under **Extra Features → Maldet Quarantine**.

`scripts/install.sh` (run as root by DirectAdmin) changes the server as follows:

| Path | What |
|------|------|
| `/usr/local/sbin/da-maldet-quarantine` | root-owned copy of the helper (0755) |
| `/etc/sudoers.d/da_maldet_quarantine_manager` | `diradmin ALL=(root) NOPASSWD:` for that helper only, checked with `visudo` first |
| `/var/lib/da-maldet-quarantine/exceptions.jsonl` | registry of the exceptions this plugin added (root, 0600) |
| `/var/log/da-maldet-quarantine.log` | action log, one JSON record per line (root, 0600) |
| `data/secret.key` in the plugin directory | per-install secret for the form tokens (diradmin, 0600) |

It ends with a self-test that diradmin can reach the helper.

---

## Upgrading

**Plugin Manager → Update.** `update.sh` runs the install steps again: a new helper copy, the sudoers rule and
permissions. The secret and the registry are kept.

---

## Uninstalling

**Plugin Manager → Uninstall** removes the helper and the sudoers rule. Exceptions this plugin added stay in
`ignore_paths`, because removing them silently would get restored files quarantined again. The registry and the log
are kept so you can see which lines they are.

---

## Development

```bash
bash tests/run.sh               # full test suite in a disposable AlmaLinux 10 container (Docker or Podman)
bash tests/run.sh almalinux:9   # same on AlmaLinux 9
bash build.sh                   # local build to build/da_maldet_quarantine_manager.tar.gz
```

The tests build the tarball, install it the way DirectAdmin does on a fake DirectAdmin and maldet layout, and cover:

- the sudo rule and access control;
- every refusal (existing file, symlinked directory, path traversal, non-DirectAdmin owner, hash mismatch);
- the rollback of a failed write;
- escaping of the exception line and of hostile file names in the pages;
- the form tokens;
- update and uninstall.

Releases: bump `version` in `plugin.conf` and `version.html`, commit, then push a tag `vX.Y.Z`. The release workflow
builds the tarball, attaches it to a GitHub release and publishes it at the repository root, where DirectAdmin's
updater fetches it (the updater does not follow the redirect of a release asset URL).

---

## License

GNU General Public License version 3 or later.
