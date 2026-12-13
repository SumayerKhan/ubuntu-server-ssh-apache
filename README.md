# Hardened Ubuntu Server: OpenSSH + Apache/PHP

![Ubuntu Server 24.04](https://img.shields.io/badge/Ubuntu_Server-24.04_LTS-E95420?logo=ubuntu&logoColor=white)
![OpenSSH](https://img.shields.io/badge/OpenSSH-9.6-333?logo=openbsd&logoColor=white)
![Apache](https://img.shields.io/badge/Apache-2.4-D22128?logo=apache&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![VMware](https://img.shields.io/badge/VMware-Workstation-607078?logo=vmware&logoColor=white)

An Ubuntu server set up and secured from a clean install. It has key-only SSH, a default-deny
firewall, and an Apache/PHP site with validated file uploads, image processing, password-protected
pages, and IP and domain-name blocking.

It runs across two physical laptops: the server is a VM on one, the client is a VM on the other,
and they connect over a local Wi-Fi hotspot with port forwarding.

**Contents:** [Architecture](#architecture) · [Features](#features) · [Security](#security) ·
[Live configuration changes](#live-configuration-changes) · [Getting started](#getting-started) ·
[Repository layout](#repository-layout)

## Architecture

```mermaid
flowchart LR
    subgraph L2["Laptop 2"]
        C["Client VM<br/>Ubuntu 24.04 desktop<br/>ssh, scp, sftp, Firefox"]
    end
    subgraph L1["Laptop 1 (host)"]
        H["Wi-Fi hotspot 10.42.0.1<br/>VMware NAT (vmnet8)<br/>port forwarding<br/>:22 and :80 to the VM"]
        S["Server VM<br/>Ubuntu Server 24.04<br/>172.16.69.128<br/>sshd :22 · Apache :80<br/>ufw default deny"]
    end
    C -- "Wi-Fi hotspot" --> H
    H -- "NAT" --> S
```

| Machine | OS | Role |
|---|---|---|
| Server VM | Ubuntu Server 24.04.5 (2 vCPU, 2 GB RAM) | OpenSSH, Apache 2.4 + PHP 8.3, ufw |
| Host laptop | Ubuntu 24.04, VMware Workstation | runs the server VM and the Wi-Fi hotspot, forwards ports 22 and 80 |
| Client VM | Ubuntu 24.04 desktop (second laptop) | SSH client and browser |

## Features

### SSH

| Feature | Implementation |
|---|---|
| Key authentication | ED25519 key pair per user; `PasswordAuthentication no`, `PermitRootLogin no` |
| Remote command execution | `ssh user@server "whoami; uptime"` |
| File transfer | `scp` and interactive `sftp` (put, get) |
| Tunneling | `ssh -L 8080:localhost:8000` reaches a port the firewall blocks |
| Remote system administration | uptime, disk, memory, sessions, `systemctl`, `journalctl`, time zone |
| Remote network administration | `ip addr`, `ip route`, `ss -tlnp`, `ufw status`, `ping` |

### Web server

| Feature | Implementation |
|---|---|
| Browser access | Apache default site on port 80 |
| File upload | [`web/upload.php`](web/upload.php): 2 MB limit, allow-list (jpg, png, gif, pdf, txt), MIME type must match the extension |
| Image manipulation | PHP GD: `imagescale` to 300 px wide, `imagefilter(IMG_FILTER_GRAYSCALE)` |
| Access control | HTTP Basic auth on `/private`, users in `.htpasswd` (hashed) |
| IP blocking | `Require not ip` on `/blocked-ip` |
| Domain-name blocking | `Require not host` on `/blocked-domain` (reverse lookup via `/etc/hosts`) |
| Logging and monitoring | `access.log`, `error.log`, live `tail -f`, `journalctl -u apache2` |

All Apache rules live in one file: [`config/apache/cse323.conf`](config/apache/cse323.conf).

Commands and expected output for every feature: [docs/walkthrough.md](docs/walkthrough.md).

## Security

| Threat | Measure |
|---|---|
| Password guessing over SSH | keys only; root login off |
| Unwanted open ports | ufw default deny incoming; only `OpenSSH` and `Apache Full` allowed |
| Uploaded web shells | PHP engine off in `/uploads` (`php_admin_flag engine off`): `.php` files are served as text, never run |
| Disguised files | extension allow-list plus real MIME check with `finfo`; sanitised, timestamped file names |
| Oversized uploads | 2 MB limit checked in code |
| Unauthorised access to private content | Basic auth with hashed passwords |
| Known bad clients | per-folder IP and host-name deny rules |
| Broken config taking a service down | every change syntax-tested before a graceful reload |

**Scope:** this is a lab setup served over plain HTTP. Before using it on a public network, add TLS,
because Basic auth does not encrypt passwords.

## Live configuration changes

Each change was made on the running server, tested from a client and rolled back. Config file
edits get a syntax check before they are applied. Full steps: [docs/live-changes.md](docs/live-changes.md).

| # | Change | Applied with |
|---|---|---|
| 1 | Allow SSH password login, then disable it again | `sshd -t`, `systemctl restart ssh` |
| 2 | Restrict SSH to some users (`AllowUsers`) | same |
| 3 | Pre-login warning banner | same |
| 4 | SSH on a second port (2222) | `daemon-reload`, restart `ssh.socket`, ufw rule |
| 5 | Close port 80 in the firewall | `ufw insert 1 deny 80/tcp` |
| 6 | Unblock / re-block a client IP | `apache2ctl configtest`, `systemctl reload apache2` |
| 7 | Change the blocked address | same |
| 8 | Add / remove a web user | `htpasswd`, `htpasswd -D` |
| 9 | Re-enable PHP in uploads (shows why it is off) | configtest, reload |
| 10 | Hide the upload folder listing | `Options -Indexes` |
| 11 | Change the home page | edit only |
| 12 | Apache on a second port (8080) | `ports.conf`, restart, ufw rule |

## Getting started

You need an Ubuntu Server 24.04 VM and a client machine with an ED25519 key pair.

**1. SSH.** On the server:

```bash
sudo apt update && sudo apt install openssh-server git
```

From the client, copy your public key and check that key login works:

```bash
ssh-copy-id -i ~/.ssh/id_ed25519.pub <user>@<server>
ssh <user>@<server>
```

Only then turn off password and root login on the server:

```bash
sudo sed -i 's/^#\?PermitRootLogin.*/PermitRootLogin no/; s/^#\?PasswordAuthentication.*/PasswordAuthentication no/' /etc/ssh/sshd_config
sudo sshd -t && sudo systemctl restart ssh
sudo sshd -T | grep -E '^(permitrootlogin|passwordauthentication)'
```

Both lines should end in `no`. If one does not, a file in `/etc/ssh/sshd_config.d/` is overriding it.

**2. Firewall**

```bash
sudo ufw allow OpenSSH
sudo ufw enable
```

**3. Apache, PHP and the site**

```bash
git clone https://github.com/SumayerKhan/ubuntu-server-ssh-apache.git
cd ubuntu-server-ssh-apache

sudo apt install apache2 php libapache2-mod-php php-gd
sudo ufw allow "Apache Full"
sudo cp web/index.html web/upload.php /var/www/html/
sudo mkdir -p /var/www/html/{private,blocked-ip,blocked-domain,uploads}
sudo chown www-data: /var/www/html/uploads
echo '<?php echo gethostname();' | sudo tee /var/www/html/uploads/test.php   # proves PHP is off here
sudo htpasswd -c /etc/apache2/.htpasswd guest
sudo cp config/apache/cse323.conf /etc/apache2/conf-available/
sudo a2enconf cse323
sudo apache2ctl configtest && sudo systemctl reload apache2
```

**4. Blocking rules.** Put your client's address in the `Require not ip` line of
`/etc/apache2/conf-available/cse323.conf` and in
`/etc/hosts` (see [config/network/hosts.line](config/network/hosts.line)), then reload Apache.

## Repository layout

```
.
├── config/
│   ├── apache/cse323.conf            all Apache access rules (4 <Directory> blocks)
│   ├── ssh/sshd_config.changes       changed sshd_config lines
│   ├── firewall/ufw-rules.txt        firewall rules
│   └── network/                      VMware port forwarding, /etc/hosts entries
├── web/
│   ├── index.html                    home page
│   └── upload.php                    upload handling and image manipulation
├── docs/
│   ├── walkthrough.md                every feature: command and expected output
│   └── live-changes.md               the 12 live changes, step by step
└── LICENSE
```

## Author

**Sumayer Khan Sajid** ([@SumayerKhan](https://github.com/SumayerKhan))<br>
Built for CSE323 Operating System Design, North South University, Fall 2026.

Released under the [MIT License](LICENSE).
