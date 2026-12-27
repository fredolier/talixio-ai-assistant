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
4. Open Talia and connect it, once (below).

### Connecting the phone
- **With a PC**: open the assistant there, *Settings* → *Security* → *Connect a phone or a PC*. In Talia, touch *Scan the code* and aim at
  the screen.
- **On the phone alone**: on the download page, touch *Connect Talia on this phone*. Talia shows the address and asks before connecting.
- **Without the camera**: in Talia, *Type the address by hand*, then the six-sign code written under the QR code.

A code works once, for two minutes. After an update from an earlier Talia, the phone usually stays connected.

Then allow the microphone, and touch the light to speak. The keyboard at the top lets you write instead.

### What the app does
- It says a short answer and shows the rest as cards. A decision shows *Yes* and *No*.
- An action you agree to by voice waits ten seconds: say « stop » or touch *Cancel*.
- In its settings (top right): answer to the word « Talia », read aloud, listen again by itself, faster answers, sounds.
- **Phone locked**: she listens, and waits for you to unlock before she shows, asks or does anything. After half a minute, she drops what was said.
- *For you*, at the bottom left, lists what waits for you. Open one to decide, choose an answer or write your own.
- *Objectives*, at the bottom right, shows what your agents work on and how far they are. Open one for the details, or to stop it.
- Your files are in the assistant: settings, *The whole assistant*.

### Record a meeting
1. Touch the two people at the top of the screen, or say « mode réunion ».
2. Tell the room, then touch *Everyone has been told*. You can turn the screen off and put the phone down.
3. The words show as they come. *What did we decide?* answers in writing, without a sound.
4. *End the meeting*, or say « fin de la réunion ». You are told when the summary is ready; it is also in the assistant's conversation.

A notification stays there as long as the phone records. Without a network, the sound is kept on the phone and leaves when the network is back.

### Have Talia at hand
In Talia's settings, *Always at hand*:
- **Tell me when something waits**: a notification, usually within a quarter of an hour. It says how many things wait, never what.
- **The phone's side button**: *Choose*, then Talia as *digital assistant app*. A long press then calls her. The names vary with the phone.
- **The headset's button** (1.299.0): a long press calls her, even with the screen off. She listens by the headset's microphone and answers in it.
  The first time, Android may ask which app to open: choose Talia, then *Always*. Some headsets give the long press to something else: it is
  set in the headset's own app. On a locked phone, your question waits until you unlock it. To be answered without that, make the headset a
  trusted device in Android's security settings (*Extend unlock* or *Smart Lock*): while it is connected, whoever holds the phone can also open it.
  What decides or changes something always waits for the phone to be unlocked. A Bluetooth speaker or a car counts as a headset.
- **In the quick settings**: a *Speak to Talia* button, at the top of the screen.
- **On the home screen**: the light to speak, and how many things wait for you.

### Disconnecting
In Talia's settings, *Disconnect this phone*. If the phone is lost: on your PC, *Settings* → *Security*, remove « Talia ».

### Changing the address
If your assistant moved, or you use another one:
- in Talia: the settings, *My assistant*, **Change**;
- or keep your finger on Talia's icon, on the home screen, then **Change the address**.

Talia keeps an address only when an assistant answers there. No need to uninstall.

When there is a new version, the app offers it in its settings. « Do I have the latest version of Talia? » answers too, on the computer
as on the phone. (1.305.0)

*Install the app* (Settings → Essentials) is something else: it puts the assistant itself on your home screen.

## On a Windows PC
1. Touch *Download talia-pc.exe*.
2. Open the file. If Windows says it protected your PC: *More info*, then *Run anyway*.
3. The first time, your assistant opens in the browser and asks whether to connect this PC: accept. There is nothing to type.
4. Leave its window open: it listens for « Talia » and answers aloud. When your assistant has no wake word model
   yet, press Enter, then ask your question at once.

If the browser does not open, the address to copy is written in the window. You can also touch *Connect by hand* on Talia's
screen, and run the command it shows in a terminal, in the program's folder (it works once, for 2 minutes).

Something does not work? `./talia-pc.exe --check` says what is missing: the assistant, the microphone, the wake word or the voice.

Another assistant: download the program from that one, and run `./talia-pc.exe pair` once.

## On an iPhone
There is no app yet: Talia works in the browser.

## « Not on this server yet »
Whoever runs the server turned off fetching Talia (`TALIXIO_TALIA_BUILD=off`), or installed it another way: they then set
`TALIXIO_TALIA_BUILD=on`.
