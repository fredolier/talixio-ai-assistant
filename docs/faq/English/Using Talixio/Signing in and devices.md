# Signing in and devices

- **Where you are signed in:** *Privacy* → *Sign-in and permissions* (or
  Settings → *Security*), tab **Devices**. Each sign-in is a device,
  named after its browser and system (« Chrome on Android », « Firefox on Linux »), with how it came in (the password, a
  pairing, another of your assistants) and its last activity.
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
- **Linked assistants:** a phone paired with one of your assistants can come into the others through it (their sign-in
  page offers it), see *Several people on one server*.
