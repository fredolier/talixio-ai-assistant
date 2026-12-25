# Downloading Talia on your phone and your PC

Talia is your assistant by voice. She works in the browser (*More* → *Talia*), and has her own app for Android and a program for
Windows.

## Where to download her
- Your name at the bottom left → *My account* → **Download Talia** (on a phone: *More* → *My account*).
- Or *Settings* → **Download Talia**, at the top of the page.
- Or on Talia's screen, under the light. If you touched *Later*, the block is in her settings (the gear), *My devices*.

The first time, your server fetches the file: a few seconds, then the download starts by itself.

## On an Android phone
1. Open this page on the phone and touch *Download Talia for Android*. From a computer, scan the QR code.
2. Open the downloaded file. Android asks once to allow installs from this browser: accept.
3. **A Samsung refuses?** *Auto Blocker* stops apps that do not come from a store: Settings → *Security and privacy* → *Auto
   Blocker*, turn it off, install, then turn it on again. It may also stop Talia's updates: do the same.
4. Talia opens on your assistant by itself. Sign in as in the browser. If it asks for the address, it is written under the
   button, with *Copy*.

### Changing the address
If Talia shows the wrong page, or your assistant moved:
- in Talia: the gear, *My devices*, **Change the assistant's address** (it is on the sign-in page too);
- or keep your finger on Talia's icon, on the home screen, then **Change the address**.

Talia keeps an address only when an assistant answers there. No need to uninstall.

When there is a new version, the app offers it in Talia's settings, *My devices*.

*Install the app* (Settings → Essentials) is something else: it puts the assistant itself on your home screen.

## On a Windows PC
1. Touch *Download talia-pc.exe*.
2. Touch *Connect this PC* and run the command shown in a terminal, in the program's folder (it works once, for 2 minutes).
3. Run `talia-pc`: it listens for « Talia » and answers aloud.

Wrong address, or another assistant: run the command of *Connect this PC* again, it replaces the first one.

## On an iPhone
There is no app yet: Talia works in the browser.

## « Not on this server yet »
Whoever runs the server turned off fetching Talia (`TALIXIO_TALIA_BUILD=off`), or installed it another way: they then set
`TALIXIO_TALIA_BUILD=on`.
