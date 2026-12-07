---
title: Verba Desktop, the app for your computer
summary: Installing Verba on Windows, Mac or Linux, signing in, the tray and pop-ups, searching everything, opening files and voice notes inside the app, settings, updates and What's new, and how IT installs it for everyone.
date: 2026-12-07
tags: chat, messaging, verba, desktop
category: help-desk
series: Verba
order: 8
---

<aside class="tldr">
Verba Desktop is Verba in its own window on your computer. It keeps running in the <b>tray</b> when you close it, so messages, mentions and calls still <b>pop up with aiku closed</b>. Download it from the card on <b>V·Home</b>, sign in with your aiku username and password, and it <b>updates itself</b>. Pictures, PDFs, Word documents, spreadsheets, videos and voice notes open right inside it. Something not working? See <a href="/docs/verba-troubleshooting">When something goes wrong in Verba</a>.
</aside>

<h2 id="install">Installing it</h2>

Open **Verba** in aiku. On **V·Home**, the card **Verba for Windows** (or **Verba for Mac**) has a **Download** button for your computer, with links for the other systems under it.

- **Windows**: open the downloaded file. Verba installs for you only, so you do not need an administrator. If Windows shows a blue box saying it protected your PC, click **More info**, then **Run anyway**. It only asks the first time.
- **Mac**: open the downloaded file and drag **Verba** into **Applications**. The first time, right-click Verba and choose **Open**, then **Open** again.
- **Linux**: download the `.AppImage` file, allow it to run (right-click, **Properties**, **Allow executing file as program**, or `chmod +x` in a terminal) and open it. It updates itself like the others.

<h2 id="sign-in">Signing in</h2>

Sign in with the same **username and password** you use for aiku. If your account uses two-step sign-in, Verba asks for the code from your authenticator app next. Your account needs two-step sign-in set up in aiku first if your organisation requires it.

Verba remembers you. You only sign in again after signing out, or if your session is ended in aiku.

<h2 id="layout">Finding your way</h2>

The strip on the left has **Home**, **V·Ops**, **Verbs**, **Desks**, **Activity** and **Calls**, with your picture at the bottom for your status and settings. The list next to it shows the chats of the tab you are on; click one to open it.

- **Activity** gathers mentions, replies and reactions. A chat clears from Activity once you read it.
- **Search Verba** at the top, or **Ctrl+J** (Cmd+J on Mac), searches every chat. Type `from:`, `in:`, `has:`, `before:` or `after:` to narrow it, then press Enter to see all results, or pick one to jump to the message.
- **Ctrl+/** shows every keyboard shortcut.
- The arrows next to the search box go back and forward through the chats you opened, like a browser.

<h2 id="tray">The tray and pop-ups</h2>

Closing the window keeps Verba running in the tray (the menu bar on a Mac). New messages, mentions and calls pop up in the corner of the screen, with a sound you can choose. **Ctrl+Shift+V** brings Verba to the front from anywhere. To quit, right-click the tray icon and choose **Quit**.

Pop-ups stay quiet while **focus mode** is on, and during your **quiet hours**. See [Focus mode and Verba notifications](/docs/verba-focus-and-notifications).

<h2 id="files">Files, pictures and voice notes</h2>

- **Pictures** open full screen when you click them. Zoom with the mouse wheel or the **+** and **−** buttons, drag to move around, double-click to zoom in on a spot, and use the arrow keys to step through the other pictures.
- **PDFs, Word documents (.docx) and spreadsheets (.xlsx, .xls, .csv)** open the same way, without downloading. A spreadsheet shows a tab for each sheet. Very large sheets show their first 2,000 rows; download the file to see the rest.
- Every file and picture has a **Download** button. Hover over a picture to see it in the top-right corner.
- **Videos** play with a bar you can drag, volume, a speed menu, full screen and picture in picture.
- **Voice notes** show a wave of the recording. Click the wave to jump, and the speed button to play at 1.5x or 2x. A voice note you are sending can be played while it uploads.

<h2 id="people">Seeing who you are talking to</h2>

Hover over a name or a picture to see their status, **local time** with the difference from UTC, and the **office** they work from. Click it for the full card, with **Message**, call buttons and how far ahead or behind you they are.

<h2 id="settings">Settings</h2>

Click your picture at the bottom left, then **Settings**:

- **Availability**: your status and when it clears, do not disturb, and quiet hours every day.
- **Notifications**: what pops up, and the sound.
- **Messages**: how messages look and which key sends.
- **Appearance**: light or dark, the colour theme, the chat background and the bubble colour, with a preview.
- **This computer**: open Verba when you sign in to the computer, the unread count on the app icon, and ringing for calls while Verba is hidden.
- **About Verba**: the version you have, **Check for updates**, and What's new.

<h2 id="updates">Updates and What's new</h2>

Verba checks for a new version when it starts and every few hours. When one is ready, a card in the bottom-right corner says so: click **Restart** and Verba updates itself in a few seconds. If you are in the middle of something, close the card and restart later; it comes back on the next check.

If your version is too old to keep working, the card cannot be closed, and Verba asks you to restart to update.

After each update, **What's new** opens once, with what changed in that version. To see it again, or earlier updates, go to **Settings › About Verba**.

<h2 id="it">For IT: installing it for everyone</h2>

The Windows installer installs per user and runs without questions with `/S`, for example `Verba_1.0.0_x64-setup.exe /S`. Push it through your device management or a sign-in script; because it installs per user, run it as the user, not as the system account. After that, Verba keeps itself up to date.
