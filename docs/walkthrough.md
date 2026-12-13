# Walkthrough: every feature, command and expected output

`<server>` is the server's address as the client sees it. **Client** = typed on the client
machine; **Server** = typed in an SSH session on the server (prompt `admin@cse323-server`).
Each Linux user has their own account and key; `admin` is used below.

## SSH

### 1. Key authentication

| Where | Command | Expected |
|---|---|---|
| Client | `ssh -i ~/.ssh/server_key admin@<server>` | logged in, no password asked |
| Server | `cat ~/.ssh/authorized_keys` | lines starting with `ssh-ed25519` |
| Client | `ssh -o PubkeyAuthentication=no admin@<server>` | `Permission denied (publickey).` |

### 2. Remote command execution

| Where | Command | Expected |
|---|---|---|
| Client | `ssh -i ~/.ssh/server_key admin@<server> hostname` | `cse323-server`; the prompt stays on the client |
| Client | `ssh -i ~/.ssh/server_key admin@<server> "whoami; uptime"` | `admin`, then the uptime line |

### 3. File transfer

| Where | Command | Expected |
|---|---|---|
| Client | `echo "hello from the client" > ~/demo.txt` | nothing |
| Client | `scp -i ~/.ssh/server_key ~/demo.txt admin@<server>:~/` | `demo.txt 100%` |
| Server | `cat ~/demo.txt` | `hello from the client` |
| Client | `scp -i ~/.ssh/server_key admin@<server>:/etc/hostname ~/from-server.txt` | file arrives on the client |
| Client | `sftp -i ~/.ssh/server_key admin@<server>`, then `ls`, `get`, `put`, `lls`, `bye` | `sftp>` prompt; files move both ways |

### 4. Tunneling (local port forwarding)

| Where | Command | Expected |
|---|---|---|
| Server | `python3 -m http.server 8000` | `Serving HTTP on 0.0.0.0 port 8000` |
| Client | `curl -m 5 http://<server>:8000` | `Connection timed out` (firewall drops it) |
| Client | `ssh -i ~/.ssh/server_key -f -N -L 8080:localhost:8000 admin@<server>` | nothing: the tunnel is open in the background |
| Client | `curl http://localhost:8080` | `Directory listing for /`: reached through port 22 |
| Client | `pkill -f "8080:localhost:8000"` | tunnel closed; `curl` now gives `Connection refused` |

### 5. Remote system administration

| Where | Command | Expected |
|---|---|---|
| Server | `uptime; df -h /; free -h` | load, disk use of `/`, about 1.9 GiB memory |
| Server | `who` | the logged-in user and the client's address |
| Server | `systemctl status ssh.socket --no-pager` | `Active: active` |
| Server | `sudo journalctl -u ssh -n 5 --no-pager` | `Accepted publickey for admin from ...` |
| Server | `timedatectl` | `Time zone: Asia/Dhaka (+06, +0600)` |

### 6. Remote network administration

| Where | Command | Expected |
|---|---|---|
| Server | `ip -br addr; ip route` | `ens33 UP 172.16.69.128/24`; `default via 172.16.69.2` |
| Server | `sudo ss -tlnp` | port 22 (sshd/systemd) and port 80 (apache2) |
| Server | `sudo ufw status verbose` | `Status: active`, rules for 22/tcp and 80,443/tcp |
| Server | `ping -c 2 <client>` | two replies |

### Service control and configuration

| Where | Command | Expected |
|---|---|---|
| Server | `sudo grep -n -E "^(PermitRootLogin\|PasswordAuthentication)" /etc/ssh/sshd_config` | `42:PermitRootLogin no`, `66:PasswordAuthentication no` |
| Server | `sudo systemctl stop ssh.socket` | new logins refused; open sessions stay alive |
| Server | `sudo systemctl start ssh.socket; systemctl is-enabled ssh.socket` | `enabled`; logins work again |

## Apache web server

### 1. Browser access and service control

| Where | Command | Expected |
|---|---|---|
| Server | `sudo systemctl status apache2 --no-pager` | `active (running)`, `enabled` |
| Client | browser: `http://<server>/` | the home page |
| Server | `sudo systemctl stop apache2` / `start apache2` | client `curl -I`: `Connection refused`, then `200 OK` |
| Server | `sudo systemctl disable apache2` / `enable apache2` | `disabled` / `enabled`; the site keeps running |
| Server | `sudo journalctl -u apache2 -n 8 --no-pager` | `Stopped` and `Started apache2.service` |

### 2. File upload and 3. Image manipulation

| Where | Command | Expected |
|---|---|---|
| Client | browser: Upload a file, choose a JPG/PNG under 2 MB | `Saved. Two new images were made from it.` and three pictures: original, 300 px copy, grayscale copy |
| Server | `ls -l /var/www/html/uploads` | `<time>_<name>.jpg`, `_small.jpg`, `_grey.jpg`, owner `www-data` |
| Client | `curl http://<server>/uploads/test.php` | the PHP source as text: PHP does not run in the upload folder |

### 4. Access control

| Where | Command | Expected |
|---|---|---|
| Client | `curl -I http://<server>/private/` | `401 Unauthorized` |
| Client | browser: `http://<server>/private/`, log in as `guest` | the private page |
| Server | `sudo cat /etc/apache2/.htpasswd` | `guest:$apr1$...` (a hash, not the password) |

### 5. IP and domain-name blocking

| Where | Command | Expected |
|---|---|---|
| Client | `curl -I http://<server>/blocked-ip/` | `403 Forbidden` |
| Server | `curl -I http://localhost/blocked-ip/` | `200 OK`: only the client is blocked |
| Client | `curl -I http://<server>/blocked-domain/` | `403 Forbidden` |
| Server | `getent hosts <client address>` | `<client address> badclient.lan` |

### 6. Logging and monitoring

| Where | Command | Expected |
|---|---|---|
| Server | `sudo tail -n 4 /var/log/apache2/access.log` | recent requests with 200 and 403 |
| Server | `sudo tail -n 3 /var/log/apache2/error.log` | `client denied by server configuration` |
| Server | `sudo tail -f /var/log/apache2/access.log`, then a request from the client | a new line appears at that moment |
