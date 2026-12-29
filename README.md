# Tools for Rust

Everything a person who runs a Rust server does by hand today: wipes by plan or at once, plugins, settings, people and the small daily things.

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

![The page of a Rust server with two wipe plans, a calendar and the history](art/page.webp)

This is not an official tool. It has nothing to do with Facepunch, uMod or Carbon.

## What you get

A page "Tools for Rust" on every server that runs the game, and only there:

- **Wipes by plan**: with the forced wipe (first Thursday of the month, 19:00 in London, summer time counted), every week, every two weeks or every month, in
  any time zone. A calendar shows what comes. Each plan has its own map, messages, backup and start, more files by pattern (`*.bak`) and commands of your own.
- **Wipe now**, step by step, with a summary before anything happens.
- **You see which files go.** The page lists the files it really found, says what each one is and lets you tick them. Files it does not know stay unless
  you tick them by name. `cfg` and `companion.id` always stay. The history shows exactly what was moved.
- **A plan shows what would go today**, before it ever runs.
- **The next map**: a new seed by chance, a seed of yours, the next one of your list, an own map from an address, or the same again. And the size.
- **Messages in the game** 60, 30, 10, 5 and 1 minutes before, in your words.
- **Back to before.** Nothing is deleted at once: the old files move into `.rusttools` on the server and come back in a moment, with seed and size. They
  do not stay for ever, see below. A backup of the panel first, if you like, with the world, the people and the plugins but without the many gigabytes of the game.
- **Plugins** for Oxide (uMod) and Carbon: what is there and whether it really loaded, search, install, update, remove and bring back. The settings of a
  plugin as a form that changes only what you touch, or as the file, checked before it is saved.
- **Permission groups** of the plugins without learning the commands.
- **Settings of the game** with a sentence on each, what is usual, and a way back to that.
- **The state on top**: how many play, frames, memory, last and next wipe, and what is wrong right now, each with the way to put it right.
- **Figures over time**: people, frames, things in the world, memory and network from a day to two months. Measured every five minutes, only while the
  server runs and only when you switched it on.
- **People**: everybody who plays or played, with search. A page per person with roles, ban, mute, and what was done from here. With our helper in the game
  also food, water, the place on the map, play time, kills and deaths, the inventory as slots, heal, feed, hurt, kill, teleport, private messages, and
  giving and taking items.
- **Updates**: see when the game, Oxide or Carbon has a new version, and restart for it by plan with messages before: at once, when nobody plays or at a
  time of the day. Never right before a planned wipe. Plugins once a day, if you want that.
- **Quick actions**: save, send a message, day, night, patrol helicopter, airdrop and cargo ship.

In English, Arabic, German, French, Spanish, Russian and Chinese.

## Every feature in pictures

### See how the server is

What runs, who plays, how fast it is and what is wrong right now stand on top of every tab. Below: the last day, week or months.

![State on top, quick actions, facts about the world and figures of a day](art/overview.webp)

### Everybody who played

People online and everybody known, with search. Owners, moderators and bans are on the same page.

![List of people with who is online, roles and bans](art/people.webp)

### A page for each person

Health, food, water, place on the map, play time, and what they carry, slot by slot. Heal, feed, teleport, message, mute or ban from here.

![Page of a person with body, inventory as slots, map and facts](art/person.webp)

### Give an item

Search by name, choose how many. Items have our own drawings, one for each kind.

![Box with a search for items and the amount](art/give.webp)

### Stay up to date

See when the game, Oxide or Carbon has a new version, and restart for it with messages before, by hand or by itself.

![Versions here and out, and the switches for restarts and plugin updates](art/updates.webp)

### Plan your wipes

Plans, a calendar of what comes and the history stand on one page. Above the tabs are the quick actions: save, message, day and night.

![Two wipe plans, a calendar and a finished map wipe in the history](art/page.webp)

### Choose when

With the forced wipe, every week, every two weeks or every month. The next dates are shown before you save.

![First step of a new plan with the four rhythms and the next dates](art/plan.webp)

### See which files go

The page lists the files it found, says what each one is and lets you tick them.

![First step of a wipe with the kinds of files and their sizes](art/what.webp)

### Pick the next map

A new seed by chance, your own seed, your own map from an address or the same again, and the size.

![Second step of a wipe with the choices for the next map](art/map.webp)

### Read it before it happens

The last step sums everything up. The old files are moved aside and can come back.

![Summary of a wipe with the files, the next map, the backup and the button to wipe](art/check.webp)

### Look after plugins

See what is there and whether it really loaded. Search, update, unload or remove.

![Oxide plugins, one of them failed to compile with the line of the error](art/plugins.webp)

### Change plugin settings in a form

Only what you touch is changed. You can also edit the file, checked before it is saved.

![Form with the settings of one plugin](art/config.webp)

### Manage permission groups

Grant permissions to groups and put people in them without the commands.

![Permission groups with what one group may do and who is in it](art/permissions.webp)

### Change the game's settings

Each setting has a sentence, what is usual and a way back to that.

![Settings of the server list with name, description and more](art/settings.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The page of a person in Arabic, laid out from right to left"> <img src="art/phone.webp" width="26%" alt="The overview on a phone">

## The helper in the game

The plain game tells its console who plays, with health, ping and time, and it can kick, ban, mute, give an item and send an airdrop. It does not say what
somebody carries or where they are, and it cannot heal or teleport anybody from the panel. For that there is `ZrzurDesk.cs`, a small plugin of ours for
Oxide and Carbon. It is installed only when you press the button on the page, and the same place takes it away again with what it counted. It answers only the
console of the server, nobody in the game can use it, and it opens no connection. Its source is in `resources/helper`.

What a page like this cannot do: bring somebody to you, because the panel stands nowhere in the game.

## Install

You need Pterodactyl v2.

**In the panel.** Download the `.pteroext` file of the [newest release](https://github.com/bloxent/rusttools/releases/latest). In the admin area open **Extensions**, press **Install**,
choose the file and tick **Enable after install**. For an update do the same with the newer file; the panel asks before it replaces the old one.

**With one press.** Our page [Bloxent](https://github.com/bloxent/bloxent#install) in the admin area lists all our extensions, installs and updates them, and goes back when
you do not like a version. You bring it into the panel once.

**With one line.** [blx](https://github.com/bloxent/bloxent) is our tool for the machine the panel runs on. It installs, updates and takes back:

    blx install https://github.com/bloxent/rusttools

The queue worker and the scheduler of the panel have to run, as the panel itself needs them.

## With Plans

With the extension [Plans](https://github.com/bloxent/plans) the owner of the panel decides per game and egg where this page is open, how often a server may be wiped within 24 hours (by hand and by plan; going back does not count), how many wipe plans it may have, and whether plugins and their permissions can be managed. Plans that exist stay and run; a planned wipe over the limit, or while the page is closed, is left out and says so in the history. Files and console of the panel are not touched by this. `tests/plans.php` tries this with a stand-in.

## Settings

Admin, Extensions, Tools for Rust:

| Setting | At the start | |
| --- | --- | --- |
| Eggs of this game | empty | Empty: found by the start command (`RustDedicated`), a tag or feature `rust`, or the name. Otherwise only these eggs |
| Old worlds to keep | 2 | When there are more, the next wipe deletes the oldest **for good**. They count towards the disk space of the server |
| Keep them for (days) | 30 | Older ones are deleted **for good**, once a day |
| Search and install from umod.org | on | Off: umod.org is never asked, also not for the newest Oxide |
| Keep people for (days) | 90 | Name, SteamID, times and counts of whoever was not seen for this long go from the panel, once a day |

## Rights

| Right | |
| --- | --- |
| `ext.rusttools.view` | See the page, plans, history and plugins |
| `ext.rusttools.wipe` | Plan, wipe, go back |
| `ext.rusttools.plugins` | Plugins and their settings, also the hidden passwords and keys in them. A plugin can do everything the server can |
| `ext.rusttools.permissions` | Permission groups of the plugins and who is in them. This can make somebody as strong as the owner in the game |
| `ext.rusttools.settings` | Settings of the game |
| `ext.rusttools.people` | Everybody who plays and played, message, mute, kick, ban, roles |
| `ext.rusttools.bodies` | What people carry; heal, feed, hurt, kill, teleport, give and take items |
| `ext.rusttools.addresses` | The IP address of a person who plays |
| `ext.rusttools.quick` | Save, message, day and night |
| `ext.rusttools.events` | Patrol helicopter, airdrop and cargo ship |
| `ext.rusttools.updates` | Restart with messages, now or for updates, plugins once a day, and the figures |

On top of these a person needs the rights of the panel for what is touched: files, console, power, startup, backups. A plan acts with the rights of the person
who saved it last. When they lose them, the plan switches itself off and says so.
The rights are asked again right before the server is stopped and before files are moved.

## What leaves your panel

The panel asks these, and only when somebody looks for plugins or updates, or switched on that the server does it by itself:

| Who | What for | Off |
| --- | --- | --- |
| `umod.org` and its pictures | Plugins, and the newest Oxide | The switch above |
| `api.steamcmd.net` | The newest build of the game | Nobody opens the tab Updates and no restart for updates is planned |
| `api.github.com` | The newest Carbon, only on servers with Carbon | The same |

They see the address of your panel, and umod.org the words and the names of the plugins. Nothing about servers or people. Browsers do not ask them.

If you use an own map, your game server and everybody who joins download it from the address you gave. The panel never asks that address, so `http` and
addresses in your own network work too, as far as the game and your players reach them.

## What is moved, exactly

- Under "What goes" stand only files with exactly a name the game gives, for example `proceduralmap.4500.1337.281.sav`, or the name of the own map in use. Any
  other file, such as `copy by hand.sav`, is among the others and goes only if you tick it by name. The list on the page, the look at a plan and the wipe use
  the same rule.
- A server still saves while it stops. What appears then goes only if it has such a name and belongs to a kind you ticked; the history marks it. Everything
  else stays, and the history names it.
- Old worlds go after the times in the settings above. The page says the last day beside "Go back".

## Backups

A wipe makes at most one backup. No backup is ever deleted without your word: if all places are taken, you choose one by name for a wipe right now, and for a
plan you say beforehand whether it should stop, wipe without a backup, or let the oldest one go that is not locked. The old one is deleted only after the new
one is complete, so for that time the server has one more than its limit.

## When something goes wrong

- The node does not answer: the wipe waits up to 30 minutes and goes on. After that it puts everything back as soon as the node is there, for up to 6 hours.
  Then the history has a button to try again. The files are still in `.rusttools`.
- The disk is full: a node does not start such a server again, so nothing is stopped or moved and the page says so. If the new map cannot be written, everything
  is put back.
- The button and a plan at the same second: one begins, the other says that a wipe is running.

## Good to know

- `.rusttools` on the server is closed for the file manager of the panel, so nobody gets around the rights by moving files there. By SFTP the owner of the
  server still reaches it.
- Passwords, keys, tokens and webhooks in the settings of plugins stay on the server until somebody asks to see them. The activity log keeps who did. They are
  found by their names, so a secret with an unusual name is not hidden.

- **Where the facts are from.** What the files are: the [wiki of Facepunch](https://wiki.facepunch.com/rust). Which of them belong to which wipe is
  written down nowhere officially. The two guides of hosts we compared (LOW.MS and ZAP-Hosting) differ on states of people, relations and clans, so these
  are not ticked for a map wipe and the page says why. Names and defaults of settings: the public list of commands at rustlas.com, December 2026.
- **Tried on the real game** (build 27502668, Oxide and Carbon), but never with a real person in it: heal, feed, teleport, give and the others were tried
  on bodies the server made itself. What a connected player sees of it was not tried.
- **Bans** need the running server, because the format of `bans.cfg` is documented nowhere. Lifting one works while it is off too.
- The server is stopped with the stop command of its egg. If it is not off within 10 minutes, no file is moved and it is not killed, since that can damage a
  world. The page shows the time left, and you can call it off. Where the egg stops it with a signal (`^C`), only the node can do that, and Wings kills a server
  that is not off after 10 minutes. Then nothing is wiped, it is started again, and the history says so.
- **A wipe that is cut off.** A panel that restarts goes on where it was. A node that goes away is waited for. If somebody starts the server by hand while files
  are moving, nothing more is moved under it: the wipe ends, says so, and the old world waits whole for the way back.
- The daily update of plugins goes by the version written in the file. A new file that still calls itself by the old version is left for your own hand.
- Asking who is online prints a list in the console. So the page asks when it is opened and when you press the button, never by itself.
- On very full servers the list of people is read from `latest.log`, which the usual images write. Without it, long lists cannot be read.
- If two plans fall on one day, only the one that clears more happens. If the panel was away for more than an hour, that wipe is left out.
- A plugin that was changed by you and has the same name on umod.org would be replaced by an update. The version before stays for the way back.
- The panel's own activity page shows its sentences only in English. For any other language it needs the extension [Languages](https://github.com/bloxent/languages); the pages of this extension do not.

## Remove it

    php artisan rusttools:clear
    blx remove rusttools

The first line deletes the old worlds and plugin files the extension keeps on the servers. Without it they stay in the folder `.rusttools` of each server.
While old worlds are kept, the removal is refused and names that command. Otherwise the tables, plans included, go with the
extension. What was set in the game stays as it is.

## Build it yourself

    blx dev

A pretended server to try everything on, in one command: `bash tests/start.sh <name of the test panel>`.

Tests: `tests/units.php` and `tests/json.mjs` for sums and reading, `tests/names.php` for a forgotten `use`, `tests/end.php` for the last lines of a wipe, `tests/panel.php` for every route and whole wipes, `tests/hard.php` for what can go wrong,
`tests/rights.php` for each route without each of its permissions and for words that try to become commands, `tests/turn.php` for the daily update of plugins,
`tests/helper.php` for a helper that is old, broken or gone, `tests/cut.php` for a wipe that is cut off in each step, and `tests/slow.php` for a server that
does not stop, with the real ten minutes, all on a real panel and node with a server that only pretends to be the game
(`tests/rust.py`).

## Made by Zrzur

This is part of [Bloxent](https://github.com/bloxent), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

Rust is a trademark of Facepunch Studios, used here only to say what this is for.

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.

The line "Bloxent by Zrzur" has to stay visible. Where it is removed or hidden, the extensions of Bloxent stop until it is back. The panel, its servers and its files are not touched, and nothing is sent to us. Other changes to the code are allowed as the license says.
