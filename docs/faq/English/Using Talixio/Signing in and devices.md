# Signing in and devices

- **Where you are signed in:** *Privacy* → *Sign-in and permissions* (or
  Settings → *Security*), tab **Devices**. Each sign-in is a device,
  named after its browser and system (« Chrome on Android », « Firefox on Linux »), with how it came in (the password, a
  pairing, a passkey, another of your assistants) and its last activity.
- **Sign a device out:** *Sign out* on its line. It is asked for the password at its next request. *Sign out the other
  devices* does it for all but the one you are using. Signing out from a device takes it off the list.
- **Connect a phone without typing the password:**
  1. On a device already signed in (your computer), open **Devices** → **Connect a phone**. A QR code appears.
  2. Scan it with the phone's camera and open the link.
  3. On the phone, tap **Connect this device**. It is signed in, and offered to install the app.
  - The code works once, for 2 minutes. The computer says which phone came in, and the phone appears in the list.
  - No authenticator code is asked of the phone: it inherits the trust of the device that showed the code. Show the code
    only to your own phone.
  - The link sends the code after a `#`: it never reaches a server log or another site.
  - Changing the password signs out every other device, and the codes not used yet stop working.
- **Sign in with your fingerprint or face (passkeys, 1.108.0):**
  - After signing in with the password, a phone or computer that can check a fingerprint or a face offers once
    « Sign in with your fingerprint or face next time? ». **Create a passkey** asks for the fingerprint (or face, or the
    device's PIN) and that is all. You can also create one in Settings → *Security*, tab **Passkeys**.
  - Next time, the sign-in page shows **Sign in with a passkey** first: touch the sensor, you are in. No password, and no
    authenticator code either: the passkey is something you have (the device) and something you are (the fingerprint).
  - On Android with Chrome, the passkey is kept by Google Password Manager.
  - The key stays on the device; this server keeps only its public part. A passkey works only at the address it was
    created on (a look-alike site cannot use it).
  - Passkeys need the app opened at its name over HTTPS (not at an IP address).
  - **Passkeys** lists them, each with its device and when it was last used; **Delete** removes one (that device asks for
    the password again). The password always works. Changing it deletes every passkey; turning the authenticator code
    on or off keeps them.
- **Linked assistants:** a phone paired with one of your assistants can come into the others through it (their sign-in
  page offers it), see *Several people on one server*.
