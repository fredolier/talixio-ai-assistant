# Signing in and devices

- **All of it on one page (1.256.0):** your name at the bottom left → **My account** (on a phone, *More* → *My account*). It shows your
  linked assistants, how you sign in and what is on, your devices, what is left of your AI, the language and the theme.
  Touch a line to change it. « Your password alone opens this assistant » means that nothing else protects it: add a passkey or a
  code by email.
- **Where you are signed in:** *Privacy* → *Sign-in and permissions* (or
  Settings → *Security*), tab **Devices**. Each sign-in is a device,
  named after its browser and system (« Chrome on Android », « Firefox on Linux »), with how it came in (the password, a
  pairing, a passkey, another of your assistants) and its last activity.
- **Sign a device out:** *Sign out* on its line. It is asked for the password at its next request. *Sign out the other
  devices* does it for all but the one you are using. Signing out from a device takes it off the list.
- **Connect a phone without typing the password:**
  1. On a device already signed in (your computer), open **Devices** → **Connect a phone or a PC**. A QR code appears.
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
- **A code by email (1.249.0):** Settings → *Security*, tab **Code by email**.
  - After your password, a browser the assistant does not know asks for a 6-digit code sent to your address. Type it, there is no
    button to press. Someone who learns your password still can't get in.
  - It is not asked again in that browser for 30 days. Untick the box on a computer that is not yours.
  - The code works once, for 10 minutes, in the browser that asked for it. *Send another code* is possible after 30 seconds.
  - To turn it on: your address, the code received there, your password. Your other devices sign in again once.
  - The assistant's email must be set up first (*Channels*). When your administrator requires the code, it is sent by the server
    and cannot be turned off here.
  - With an authenticator app on, its code is asked instead and no email leaves. A passkey needs no code.
- **How long a sign-in lasts (1.249.0):** same page, tab **How long a sign-in lasts**: 8 hours to 90 days, counted from the
  sign-in, on every device. By default you stay signed in as long as you come back within 30 days.
- **Linked assistants:** a phone paired with one of your assistants can come into the others through it (their sign-in
  page offers it), see *Several people on one server*.
