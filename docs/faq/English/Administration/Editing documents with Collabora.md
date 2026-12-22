# Editing Word, Excel and PowerPoint with Collabora Online

With **Collabora Online**, Word, Excel, PowerPoint and OpenDocument files open on an **Edit** tab of the library's
reader, and **New** makes a blank Word document, Excel spreadsheet or PowerPoint presentation. Each save is a new
version of the file (the earlier one stays in its versions), read and indexed again. Without it, these files keep
their read-only preview. Collabora needs about **2 GB of memory**.

## On a Docker server (several people)
Admin page → **Services** → *Documents* → **Turn on**. Or from the command line:
```bash
sudo deploy/docker/install-stack.sh --domain assistant.example.com --with-collabora
```
Collabora starts with the stack (the `collabora/code` image, downloaded the first time) and is served at
`https://assistant.example.com/collabora`. Every assistant gets its address by itself: nothing to set. The option is
kept in `deploy/docker/.env`; set `COLLABORA_IMAGE` there to pin a version, `OFFICE_MEM` and `OFFICE_CPUS` to change
its limits. Collabora fetches and saves the files at the assistants' own address, through this machine. Being on this
server, it is not an outside request: the confidentiality levels let every space use it.

## On a single server (install.sh)
Run Collabora next to Talixio, reachable from this machine only:
```bash
sudo docker run -d --name collabora --restart unless-stopped -p 127.0.0.1:9980:9980 \
  -e "aliasgroup1=https://assistant.example.com:443" \
  -e "extra_params=--o:ssl.enable=false --o:ssl.termination=true --o:net.service_root=/collabora" \
  collabora/code
```
Then let the web server pass `/collabora` to it. With the Caddy that `install.sh --domain` set up, add inside the site
block of `/etc/caddy/Caddyfile`, before the other lines, then `sudo systemctl reload caddy`:
```
handle /collabora/* {
    reverse_proxy 127.0.0.1:9980
}
```
(nginx: a `location /collabora/` with `proxy_pass http://127.0.0.1:9980;`, `proxy_http_version 1.1;` and the
`Upgrade` and `Connection "upgrade"` headers: the editor uses a WebSocket.)

Last, in **Settings → Documents**: **Collabora Online address** `https://assistant.example.com/collabora`, and (under
the advanced settings) **Collabora address seen from this server** `http://127.0.0.1:9980/collabora`. Reload the page:
office files now open on the Edit tab.
In full screen the editor takes the whole screen, a thin bar on top with **Exit full screen** (Esc stays in the editor).

## A Collabora elsewhere
You can give the address of a Collabora you trust on another server. It then reads each file you open: it is an
**outside request**, refused in a confidential or secret space (and in a file of such a space's folder, whatever space
you open it from), subject to the Europe lock, and written in the journal of outside requests. Its `aliasgroup1` must
allow your assistant's address.

## No Edit tab?
When Collabora is set up but does not answer, a Word file opens read-only, and the reader says so with the address it
asked and what went wrong. Talixio waits 4 seconds at most, then asks again after 5 minutes (or as soon as the address
changes in Settings). On the Docker stack, check:
```bash
cd deploy/docker && sudo docker compose ps collabora      # running, not restarting
sudo docker logs --tail 50 talixio-collabora              # an error at start, or killed for lack of memory
sudo docker exec talixio-<name> curl -sS -m 5 -o /dev/null -w '%{http_code}\n' http://talixio-caddy:9980/collabora/hosting/discovery
```
The last line, from an assistant's container, must print `200`. If Collabora restarts in a loop, give it more memory
(`OFFICE_MEM=3g` in `deploy/docker/.env`, then `install-stack.sh` again).
If its log repeats `Waiting for a new child`, Collabora cannot start the helper that opens documents: before 1.102.2
the stack forbade it. Update Talixio, then run `install-stack.sh` again.
If the editor stays on « Connecting… » then says « WOPI host not authorised », Collabora cannot reach the assistant's
address to read the file (`CheckFileInfo` … `Timeout` in its log). Since 1.102.4 (1.102.5 behind another proxy) it reaches it on Caddy directly: update,
then run `install-stack.sh` again.

## Good to know
- The editor gets a key for one file, valid four hours, kept on the server only as a fingerprint; never your password.
  It can only read a file in a folder you cannot change (the tab is then called **Document**).
- A file is saved only under the editor's lock; one changed another way since the editor opened it is not overwritten.
- The editor shows « You » as the author. Saving under another name from the editor is not offered.
- After changing the address in Settings, reload the page.
