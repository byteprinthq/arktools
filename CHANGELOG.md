# Changelog

## 1.0.5

- Byteprint is called Bloxent now, and its command `byp` is `blx`. Only the name changes: your settings and your data stay as they are
- The line "Bloxent by Zrzur" stands on every page of this extension and has to stay: without it the extensions of Bloxent stop until it is back. The panel goes on, and nothing is deleted or sent
- A fingerprint of its own shows that the extension is ours

## 1.0.4

- The panel reacts quicker: the look of the dialogs no longer makes the browser go over the whole page again after every small change on it
- Quieter in the background: nothing runs on the schedule of the panel while nothing is planned or waiting
- What asks a node runs in the queue of the panel, no longer inside its schedule: a node that is slow holds up no schedule of a server, and one that does not answer is left alone for a while

## 1.0.3

- In a long list the rows keep their height and the list scrolls, instead of the rows being pressed together

## 1.0.2

- Every page of the panel starts faster: the addresses of Tools for ARK are only read when somebody asks for them
- The README says what stays in the panel and on the servers when it is removed, and how to delete it

## 1.0.1

- Each tab is a step the browser's back button takes back, and a link to a tab works while the page is open. Old links stay.
- Changes that are not saved are no longer lost without a word: the page asks before a tab, a link or the back button leaves them.
- With Roost 2.4 the tabs stand in one row with the other pages of the game.

## 1.0.0

Repaired after an audit, before any release:

- Pages in other languages than English showed the names of words when the panel had not loaded them.
- A wipe or way back with many files runs in the queue, fifty files at a time, shows how far it is and can be stopped.
- The end of an event compares numbers (the game writes 20.000000), waits and tries again when the server is busy, suspended or starting,
  is only put off when its restart is called off, and always warns with words.
- A folder with more than 50,000 files is refused in words; work that took the queue worker down three times is ended, not repeated.
- One failed question "does this server get the page" no longer hides the page.
- A server started or a node lost right after an event was set on a stopped server no longer cancels the event's end.
- Notes of admins and whitelist stay when mods are saved. A second change during long work is answered with "busy".
- The cluster page says only what it checked. Big player lists and many save files no longer break a page.
- With Zrzur Bot: a rate event began, ended or could not be ended, and a wipe is done.
- Work in the background no longer lets the memory of the panel's queue grow from hour to hour.


First version: overview, map, mods, rates and timed events, people, saves and wipes with a way back, clusters, restart with warnings.
Seven languages. Works with Plans. Not yet tried with a real game server.
- Rates the game wrote with six places read 1.0 and are not marked as wrong; names in Arabic stand at the beginning of the row
