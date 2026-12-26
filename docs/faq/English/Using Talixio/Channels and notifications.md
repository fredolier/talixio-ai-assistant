# Channels and notifications

## App notifications
**Settings → Channels** → *Turn on for this device* (on iPhone: first add it to the Home Screen and
open it from there). One device at a time; no extra service. *Send a test notification* to check.

## Reading your notifications in the app
Everything the assistant sends (reminders, scheduled tasks, job reports, approvals, alerts) is also kept in
the app: **Notifications** in the menu (on a phone, in the bottom bar). A red number shows how many
are unread; the app icon counts them too, with the approvals waiting. Tap one to open its conversation and
mark it read, or *Mark all read*. Opening the page also clears them from the phone's lock screen.
The last 200 are kept, for 60 days. In a Secret space, the list only says where to look.

## Which notification goes where
Since 1.68.0 each notification has a kind, and **Settings → Channels → Notifications → Channels per kind of notification**
is a table: one row per kind, one column per channel. Tick where each kind may reach you. By default:
- **Approvals**, **Agents: a question, a decision, a problem** and **Agents: what is done** (a finished turn, a file sent, an
  objective met): app notifications only;
- **Reminders, routines and briefings**: the channels ticked in *Channels used*;
- **Security** (failed sign-ins, a shared link opened, another assistant paired or unpaired): every channel;
- **System** (an update, a failed backup, jobs interrupted by a restart, a transfer): app notifications and email.

A channel not ticked in *Channels used* stays off for every kind. The **Notifications** page of the app keeps them all,
whatever the table says. *Send a test notification* tries every channel used.

## Fewer notifications, and a silent night
Since 1.289.0 what needs you rings at once, and what your agents have only *done* waits up to an hour, to come in one message. What you read in the
app meanwhile does not ring. From 23:00 to 8:00 nothing rings but security and your reminders: the rest comes at 8:00, in one message, what waits
for you first. The **Notifications** page has everything at once, night included.
In **Settings → Channels → Notifications**: *Silent at night* takes two hours (`22-7`) or `off`; *Group what your agents have done* takes minutes,
0 for each at once. If the assistant's background worker is stopped, nothing waits: every notification leaves at once.

## Approvals
An approval notice says what is asked and its number: approve or refuse it in the app, under the
conversation it comes from (the notification opens it). The same action asked again while the first request waits does not make a second request.
A command you approved in a Confidential space (the sandbox with internet) runs without being asked a second time; so
does a script changed since you last approved it, or a script saved after reading content written by others: the request
shows its code under *Show the details*, and your approval is for that code only (changed before you answer, it does not
run). A request always holds the whole command or code, even when its summary shows only the start (*… more characters:
see the details*): two commands that differ only after that start are two requests.

## Your coding agents
The agent board (Agents) counts the sessions in *Needs you* on the **Agents** entry and on its
first page. **Notify me**, at the top of the board, chooses what is also sent as a notification: *Permission requests* (the
default), *Permissions and finished turns*, or *Nothing*.

## Reports from your agents
Since 1.45.0 your coding agents report on the board (Agents). The red count on the **Agents** entry counts
the sessions in *Needs you*; the board's **Notify me** setting chooses what reaches your phone (see above). The cloud
orchestrator's *Fleet reports* switch went with it.

## Telegram
Create a bot with @BotFather, put its token in Settings → Telegram, then message the bot: it replies
with your id, which you add to the *Allowed chat ids* list.
Messages go out without link previews: Telegram would otherwise open the addresses they contain.

## Signal
You need a number dedicated to the assistant (a prepaid SIM card or an eSIM that can receive a text message).
Settings → Signal: the assistant's number and yours, then the registration:
- simple install: `sudo talixio signal register`, then `sudo talixio signal verify 123456`;
- under Docker: `docker exec -it talixio-<you> talixio signal register`, then `… verify 123456`, then `docker restart talixio-<you>`.
If a captcha is requested: https://signalcaptchas.org/registration/generate.html, then
`register --captcha 'signalcaptcha://…'`.

## Email
To write to the assistant by email and receive its messages: Settings → *Assistant's email* (SMTP, IMAP, allowed senders).
The assistant's messages (scheduled tasks, briefing, reports, replies) arrive formatted: a card with the title,
the space and its color, the message's headings, lists, tables and links, and a button that opens the app.
For the links and the button to work, the app must know its address: opening it once in the browser is enough
(or Settings → *Public address*). An email the assistant sends to you alone from your own mailbox (a news recap) looks the
same; those sent on your behalf to other people stay plain, without this frame. They all follow the width of the screen, phone
or computer; a long web address in the text shows as the name of its site.

**Verified senders.** With *Require a verified sender (SPF/DKIM)* ticked (the default), the assistant only answers an email
your mail server has checked. Since 1.35.35 it also needs *Name of your mail server in Authentication-Results*
(advanced settings): the first word of the `Authentication-Results:` line your server adds to a received email
(open a received email's source, e.g. `mx.example.com`). Without it, no email is answered and *Settings → Channels* says so, with the
name the last email gave: a sender could otherwise write a line that looks like your server's. Not needed with Gmail and
Microsoft 365 (known from the IMAP server's name). On a server for several people, the admin page can set it once for
everyone (*Settings* → *Incoming email for everyone*); a person's own setting wins.
The assistant's mails load no image from outside when you open them: an image is shown as a link to it.

## Outlook / Microsoft 365 mailboxes
Microsoft is turning off passwords for SMTP and IMAP (smtp.office365.com, outlook.office365.com); many
tenants already refuse them ("535 5.7.3 Authentication unsuccessful" or "5.7.30"). Sign in with the
Microsoft account instead:
1. Set up the Microsoft app under Settings → *Calendar* → *Outlook / Microsoft 365* (steps 1 to 5), and
   add the delegated permissions *SMTP.Send* and *IMAP.AccessAsUser.All*.
2. In the email settings (the assistant's, or your mailbox's), *Sign-in* → *Microsoft 365 account (OAuth)*: the servers
   change to Microsoft's (smtp.office365.com, outlook.office365.com); save. The account's token is only ever
   sent to Microsoft's servers.
3. Press *Connect with Microsoft* and sign in with that mailbox's account. Leave the password empty.
   Back in Settings it reads *Connected as …*. If the button is still there, the reason the sign-in failed
   shows under it (a wrong or expired app secret, a permission not granted…).
The assistant's address, your mailbox and the calendar each have their own connection.
In the Microsoft 365 admin center, *Authenticated SMTP* must stay enabled for the mailbox
(Users → the user → Mail → Manage email apps), even with this sign-in.

## Gmail mailboxes
Google refuses your Google account password over IMAP and SMTP ("Application-specific password required").
Use an app password instead:
1. Turn on 2-Step Verification on the Google account (myaccount.google.com → Security).
2. Create an app password at https://myaccount.google.com/apppasswords (any name, e.g. "Talixio").
3. In the email settings: IMAP server *imap.gmail.com*, port 993; SMTP server *smtp.gmail.com*, port 465 (left
   empty, the SMTP server becomes smtp.gmail.com on its own); user = your full Gmail address; password = the
   16 letters of the app password (with or without the spaces). Save, then *Check now*.
If the password is refused, the message under the mailbox now says what to do. On a Google Workspace account, the
administrator can turn off IMAP or app passwords: ask them if the app passwords page says it is not available.

## ntfy
Another way to receive notifications: Settings → *Notifications* → *ntfy address*, with a long, random topic.

## Notifications without content
Settings → *Notifications without content*: "New message in …" instead of the start of the answer.
This is automatic in Confidential and Secret spaces.

Only allowed senders get an answer, on every channel.
