---
paths:
  - app/Enums/SysAdmin/User/UserNotificationEnum.php
---

# User

## Send through deliverTo, not channelsFor (focus mode)
Raul, 18 Nov 2026: users can turn on focus mode (the button next to the search, 🧘 while it is on and 🌴 on leave, never a moon, which means the dark view: Raul, 26 Dec 2026; 30 min, 1 h, 4 h or 8 h; settings.focus_until, User::isFocusing). Code that sends a notification picks channels with UserNotificationEnum::deliverTo($user), which drops browser push while the user is focusing. channelsFor() is only for showing the user's chosen channels. In the browser, every pop-up and sound goes through isFocusOn() (useFocusMode.ts). The bell and email still arrive.

## No Slack notification channel; a stored 'slack' choice reads as browser push
Raul, 3 Dec 2026 (INI-462). CHANNELS is email and browser only: aiku sends no personal notification to Slack (no bot DMs; the bell is always on). Choices saved before still hold 'slack' in users.settings.notifications; channelsFor reads that as 'browser', so whoever chose Slack keeps an interrupting channel. There was no data migration: the old value drops out the next time the person saves their profile. Do not add a Slack (or Verba) channel back, and do not remove the mapping as dead code.
