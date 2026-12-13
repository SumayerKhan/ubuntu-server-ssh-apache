# Live configuration changes

Every change follows the same workflow while the services keep running:

1. **Edit** the config file.
2. **Test** it: `sudo sshd -t` or `sudo apache2ctl configtest` (`Syntax OK`).
3. **Apply** it: `sudo systemctl restart ssh` or `sudo systemctl reload apache2` (graceful, no dropped connections).
4. **Prove** it from the client.
5. **Roll back** and prove again.

`<server>` is the server's address as the client sees it.

## SSH

### 1. Allow password login, then disable it

| Step | Command | Expected |
|---|---|---|
| Edit | `sudo nano +66 /etc/ssh/sshd_config`: `PasswordAuthentication no` → `yes` | |
| Apply | `sudo sshd -t && sudo systemctl restart ssh` | nothing printed |
| Prove | client: `ssh -o PubkeyAuthentication=no admin@<server>` | password prompt, login works |
| Log | `sudo journalctl -u ssh -n 8 --no-pager` | `Accepted password for admin` |
| Roll back | `yes` → `no`, test, restart | client: `Permission denied (publickey).` |

### 2. Allow only some users

| Step | Command | Expected |
|---|---|---|
| Edit | add `AllowUsers admin alice` at the end of `/etc/ssh/sshd_config` | |
| Apply | `sudo sshd -t && sudo systemctl restart ssh` | |
| Prove | client: log in as `bob`, then as `alice` | `bob`: `Permission denied (publickey).`; `alice` logs in |
| Roll back | delete the line, test, restart | `bob` logs in again |

### 3. Pre-login warning banner

| Step | Command | Expected |
|---|---|---|
| Edit | `echo "Authorised users only" \| sudo tee /etc/issue.net`; add `Banner /etc/issue.net` to `sshd_config` | |
| Apply | `sudo sshd -t && sudo systemctl restart ssh` | |
| Prove | client: any SSH login | the banner text before the login |
| Roll back | delete the `Banner` line, test, restart | no banner |

### 4. Second SSH port (2222)

| Step | Command | Expected |
|---|---|---|
| Edit | `sshd_config` line 23: `#Port 22` → `Port 22`, add `Port 2222` | |
| Apply | `sudo sshd -t && sudo systemctl daemon-reload && sudo systemctl restart ssh.socket && sudo ufw allow 2222/tcp` | `Rule added` |
| Check | `sudo ss -tln \| grep -E ":22 \|:2222 "` | both ports listening |
| Prove | client: `ssh -p 2222 -i ~/.ssh/server_key admin@<server> hostname` | `cse323-server` |
| Roll back | remove `Port 2222`, restore `#Port 22`, test, `daemon-reload`, restart `ssh.socket`, `sudo ufw delete allow 2222/tcp` | client with `-o ConnectTimeout=5`: `Connection timed out`; port 22 still works |

On Ubuntu 24.04 the port is held by `ssh.socket`, so a port change needs `daemon-reload` and a socket restart.

## Firewall

### 5. Close the web port

| Step | Command | Expected |
|---|---|---|
| Apply | `sudo ufw insert 1 deny 80/tcp` | `Rule inserted` (above the allow rule, so it wins) |
| Prove | client: `curl -m 5 -I http://<server>/` | `Connection timed out` |
| Roll back | `sudo ufw delete deny 80/tcp` | `200 OK` again |

## Apache

### 6. Unblock and re-block a client IP

| Step | Command | Expected |
|---|---|---|
| Edit | `cse323.conf` line 16: comment out `Require not ip ...` | |
| Apply | `sudo apache2ctl configtest && sudo systemctl reload apache2` | `Syntax OK` |
| Prove | client: `curl -I http://<server>/blocked-ip/` | `200 OK` |
| Roll back | remove the `#`, test, reload | `403 Forbidden` |

### 7. Change the blocked address

| Step | Command | Expected |
|---|---|---|
| Edit | `cse323.conf` line 16 and the `badclient.lan` line in `/etc/hosts`: old address → new client address | |
| Apply | configtest, reload; `getent hosts <new address>` | `<new address> badclient.lan` |
| Prove | new client: `/blocked-ip/` and `/blocked-domain/` | `403 Forbidden` twice |

### 8. Add and remove a web user

| Step | Command | Expected |
|---|---|---|
| Add | `sudo htpasswd /etc/apache2/.htpasswd demo` (password twice) | `Adding password for user demo` |
| Prove | client: `curl -I -u demo:<password> http://<server>/private/` | `200 OK` |
| Remove | `sudo htpasswd -D /etc/apache2/.htpasswd demo` | `401` again |

### 9. Re-enable PHP in uploads (why it is off)

| Step | Command | Expected |
|---|---|---|
| Edit | `cse323.conf`: comment out `php_admin_flag engine off`; configtest, reload | |
| Prove | client: `curl http://<server>/uploads/test.php` | `cse323-server`: an uploaded script would now RUN |
| Roll back | remove the `#`, configtest, reload | the script is shown as text again |

### 10. Hide the upload folder listing

| Step | Command | Expected |
|---|---|---|
| Edit | uploads block: add `Options -Indexes`; configtest, reload | |
| Prove | client: `http://<server>/uploads/` | `403 Forbidden`; single files still load |
| Roll back | delete the line, configtest, reload | the listing is back |

### 11. Change the home page

| Step | Command | Expected |
|---|---|---|
| Edit | `sudo nano /var/www/html/index.html` | |
| Prove | refresh the browser | the new content, no reload needed |

### 12. Apache on a second port (8080)

| Step | Command | Expected |
|---|---|---|
| Edit | `/etc/apache2/ports.conf`: add `Listen 8080` | |
| Apply | configtest, `sudo systemctl restart apache2`, `sudo ufw allow 8080/tcp` | |
| Prove | client: `curl -I http://<server>:8080/` | `200 OK` |
| Roll back | remove the line, restart, `sudo ufw delete allow 8080/tcp` | no answer on 8080 |
