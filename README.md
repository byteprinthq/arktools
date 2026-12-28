# Tools for ARK

What a person who runs an ARK server does by hand, on one page: the map, mods, rates and weekend events, players, wipes with a way back, and
clusters. For ARK: Survival Evolved and Survival Ascended.

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

![The overview of an ARK server with its players, mods, running event and last changes](art/page.webp)

This is not an official tool. It has nothing to do with Studio Wildcard, Snail Games or CurseForge.

**Not tried with a real game server.** Everything was tried against a pretended server (`tests/ark.py`) on a real panel and a real node.

## What you get

A page "Tools for ARK" on every server that runs the game, and only there:

- **Overview.** Running or not, map, who is on, mods, cluster, and a list of what deserves a look: a weak or missing admin password, a whitelist
  that lets nobody in, two different mod lists, rates set in the start command, a change that waits for a restart, a cluster that is not complete.
- **Map.** The maps of your edition, or a map from a mod by its number and name. Nothing is deleted when you change.
- **Mods.** In loading order, added by number (or Steam Workshop address), moved, removed, with your own note for each.
- **Rates.** Experience, taming, harvest and the breeding times, with four presets (official, gentle, fast, breeding weekend). Every value that
  changes is shown before it is written.
- **Events.** The same, for 3 hours to a week. At the end the old values come back by themselves, with warnings and a restart. A value somebody
  changed in the meantime stays.
- **People.** Who is online, kick, ban, the whitelist, the admins of the game.
- **Saves and wipe.** Save now; remove only the wild creatures; wipe one map or everything, after seeing which files go and which stay. Wiped files
  are moved aside and can come back.
- **Cluster.** Link your ARK servers: one ID, one shared folder, what may travel, and a plain sentence on every server for what is still missing.
- **Restart with warnings** in the game: 30, 15, 10, 5, 2 or 1 minutes before, in your words.

In English, Arabic, German, French, Spanish, Russian and Chinese.

A wipe moves its files fifty at a time in the queue. It shows how far it is and can be stopped; what was moved can come back.

With the extension Zrzur Bot, the owner and the administrator's rules can hear when a rate event began or ended, when its end could not be done
yet, and when a wipe is done.

## Every feature in pictures

### See how the server is doing

The overview shows the map, players, mods, cluster and a running event, with the last changes. You can restart with warnings, save the world and set the time of day here.

![Overview with status, buttons for restart and save, and the last changes](art/page.webp)

### Change the map

The maps of your edition are listed, and the one in use is marked. Changing the map deletes nothing.

![List of the maps of ARK: Survival Evolved with The Island as the current one](art/map.webp)

### Keep the mod list

Mods stand in loading order with your own note for each. Add one by its number, move it or remove it.

![Three mods with numbers, notes and buttons to move and remove them](art/mods.webp)

### Set the rates

Pick a preset or type values. Now and new stand next to each other before anything is written.

![Rates table with the Fast preset chosen and the new values marked](art/rates.webp)

### See every change before you apply it

The dialog lists each value that changes. With a time limit it is an event, and it says when the old values come back. Players are warned in the game first.

![Dialog listing each rate from old to new, the end of the event and the warning times](art/event.webp)

### Follow a running event

While special rates run, the page says when they end. You can end the event now or keep the values.

![Rates page saying the special rates end in two days, with buttons to keep or end them](art/running.webp)

### Look after the players

See who is online, kick or ban, keep the whitelist and the admins of the game.

![Players online, a ban made from the page, the whitelist and the admins](art/people.webp)

### Save and wipe

The worlds and the files of the saves are listed. A wipe can be undone from Ways back.

![Worlds on the server, the saved files by sort, wipe buttons and a way back](art/saves.webp)

### Know which files go

Before a wipe you see what goes and what stays. The files are moved aside, not deleted.

![Wipe dialog showing what goes and what stays](art/wipe.webp)

### Link servers to a cluster

Each server says what is still missing for transfers, and you choose what may travel.

![A cluster of two ARK servers with what each one still needs and the transfer rules](art/cluster.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same overview in Arabic, laid out from right to left"> <img src="art/phone.webp" width="26%" alt="The overview on a phone">

## Install

You need Pterodactyl v2.

**In the panel.** Download the `.pteroext` file of the [newest release](https://github.com/bloxent/arktools/releases/latest). In the admin area open **Extensions**, press **Install**,
choose the file and tick **Enable after install**. For an update do the same with the newer file; the panel asks before it replaces the old one.

**With one press.** Our page [Bloxent](https://github.com/bloxent/bloxent#install) in the admin area lists all our extensions, installs and updates them, and goes back when
you do not like a version. You bring it into the panel once.

**With one line.** [blx](https://github.com/bloxent/bloxent) is our tool for the machine the panel runs on. It installs, updates and takes back:

    blx install https://github.com/bloxent/arktools

The queue worker and the scheduler of the panel have to run, as the panel itself needs them.

Seven languages: English, Arabic, German, French, Spanish, Russian, Chinese. The panel takes the word in its menu from the package, so that one stays
English unless the extension [Languages](https://github.com/bloxent/languages) is installed.

## How a change reaches the game

The game writes `GameUserSettings.ini` and `Game.ini` itself when it stops, so a change made while it runs would be lost. Rates and transfer rules
are therefore written only while the server is off: the page warns the players, saves (`SaveWorld`), stops, writes, and starts again. The server is
never killed: if it does not stop within 10 minutes, nothing is changed. Only the lines that change are touched; comments, unknown keys, line ends
and UTF-16 files stay as they are.

The console commands reach the game because the usual eggs connect the panel console to the game inside the container. No port has to be opened.

## Settings

Admin, Extensions, Tools for ARK:

| Setting | At the start | |
| --- | --- | --- |
| Eggs of this game | empty | Empty: found by the start command (`ShooterGameServer`, `ArkAscendedServer`), a tag or feature `ark`, or the name |
| Wipes that can be undone | 3 | Older files are deleted **for good**, once a day. They count towards the disk |
| Keep them for (days) | 30 | |

## Rights

| Right | |
| --- | --- |
| `ext.arktools.view` | See the page |
| `ext.arktools.settings` | Map, mods, rates, events |
| `ext.arktools.people` | Who is on, kick, ban, whitelist |
| `ext.arktools.admins` | Admins of the game. They can do everything in the game |
| `ext.arktools.wipe` | Wipe and go back |
| `ext.arktools.cluster` | Clusters |
| `ext.arktools.restart` | Restart with warnings, save, time of day |

On top of these a person needs the rights of the panel for what is touched: files, console, power, startup. A job checks them again before it stops
the server and before it changes anything; an event whose author lost a right does not turn itself back, says so and tries again, until somebody who may ends it or keeps the values.

## With Plans

`plans.json`: open on `ark-se` and `ark-sa`; limits for mods per server, servers per cluster, and whether timed events are allowed. Without Plans,
no limits.

## Limits, said openly

- **Cluster folder.** Two servers only share files if an administrator gives them a mount of the panel on the same node (Admin, Mounts; the node
  also has to allow the folder). The page checks this and says so. Transfers were not tried with a real game, and on Ascended, which runs under
  Proton, check how the game reads the path.
- **A server that was just started.** For some seconds the node still calls it off. A file written then is looked at again eight seconds later,
  and the change is reported as not done if the server came up. A node that takes longer than that to react is not caught.
- **Very many save files.** The page asks the node for folders itself, because the panel's own listing runs out of memory after some
  thousands of files; the panel's Files page can do the same there. Tried with 20,000.
- **Cluster checks** are only what the panel can see: it cannot ask the node whether it allows the shared folder.
- **Who is online.** The exact answer of `ListPlayers` is not documented. If it looks different from what is expected, the page shows what came.
- **Bans.** Only bans made from this page are listed; the game keeps its own list.
- **Save files.** They are sorted by their endings (`.ark`, `.arkprofile`, `.arktribe`, `.bak`). Anything else is listed as other and goes only
  with a whole wipe.
- **The day in the game** is not shown: no documented command tells it.
- Changing the map of a mod needs its exact name; a wrong one keeps the game from starting.
- On Ascended the whitelist is turned on with `-exclusivejoin`; it is in the wiki, but not tried here with a real server.

Mod search is not part of this: the Market extension has stores; this page takes numbers. All settings of the game, one by one, are in the Config
extension.

## Remove it

    blx remove arktools

No file of a server is touched: what was set in the game stays, and so does the folder `.arktools` of each server, with the files a wipe moved aside.

The four tables `arktl_jobs`, `arktl_state`, `arktl_clusters` and `arktl_members` stay in the panel's database (past and planned work, notes, names and
ends of bans, clusters) and are used again after a new install, so what was planned runs again. `DROP TABLE arktl_members, arktl_clusters, arktl_state, arktl_jobs;` and
`DELETE FROM migrations WHERE migration LIKE '%arktools%';` remove them.

## Tests

    bash tests/run.sh <panel>        words, units, then every route on a real panel with the pretended server
    bash tests/run.sh <panel> audit  faults found once, among them a wipe of 20,000 files

## Made by Zrzur

This is part of [Bloxent](https://github.com/bloxent), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.

The line "Bloxent by Zrzur" has to stay visible. Where it is removed or hidden, the extensions of Bloxent stop until it is back. The panel, its servers and its files are not touched, and nothing is sent to us. Other changes to the code are allowed as the license says.
