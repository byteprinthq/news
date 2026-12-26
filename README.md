# News

Tell people what is new, what is planned and what is broken, right where they look anyway. A status page answers the question "is it down or is it me".

Made by [Zrzur](https://zrzur.com), part of [Byteprint](https://github.com/byteprinthq): extensions and a new look for Pterodactyl v2.

![The page News with trouble, planned work and good news](art/page.webp)

## What you get

- **A quiet line, not a loud box.** It stands in the empty part of the bar at the top, or floats at the lower edge. It never takes room from the page, so
  nothing jumps when it arrives. Several notes fold into one line. A press opens them in full.
- **For the right people.** Everywhere, on the server list, on the servers of a node or an egg, on certain servers, on the sign-in page, or for administrators
  only. In the server list a small dot and a word stand beside the servers it is about.
- **Four kinds:** information, planned work, trouble, good news. Told apart by a small dot and by words.
- **Planned work** with a beginning and an end, told some hours or days ahead, repeated every day, week or month. 22:00 stays 22:00 when summer time ends.
- **Trouble with updates:** looking into it, cause found, watching, solved.
- **Seven languages,** each with its own text. Where one is missing, people read the first one you wrote. The preview shows exactly what people will see.
- **Everything that was** stays under News in the account, with a small number for what is new. Closing hides a note only for the
  person who closes it, on all their devices. Ending it for everybody is a button of its own on the writer's page, and it asks first.
- **Email,** if you want, to the people a note is about, at a pace you choose. Everybody can switch these emails off in their account.
- **A status page for guests,** off until you switch it on: whether each node answers, the last 90 days as a bar, trouble, planned work, an Atom feed and JSON.
- **It notices by itself** when a node stops answering, writes a draft or a note, and ends it when the node is back. A draft nobody used
  goes away then; one that somebody changed stays and says that the node answers again.

## Every feature in pictures

### Read what is going on

A quiet line stands at the edge of the page. It takes no room from the page. Several notes fold into one line with a number.

![The server list with a line about trouble and a dot beside one server](art/line.webp)

### Open the line

A press opens the notes in full. A note that may be closed has a button that hides it for you.

![The opened line with a trouble, planned work and good news](art/opened.webp)

### Read it on the server it is about

On a server you also get the notes written for that server.

![The console of a server with the opened notes](art/server.webp)

### Look back

Under News in the account stands everything that was. You can switch the emails off there.

![The page News with notes of the last days](art/page.webp)

### Read it before signing in

A note marked for the sign-in page is there for guests, with a link to the status page.

![The sign-in page with a line about planned work](art/signin.webp)

### Look at the status page

Guests see whether the chosen nodes answer, the last 90 days, trouble and planned work. It is off until the owner switches it on.

![The status page for guests](art/status.webp)

### See all notes

Drafts, what people see now and what is past. A note can be ended for everybody.

![The list of notes in the admin area](art/admin.webp)

### Write a note

Choose the kind, write in seven languages, and see beside it exactly what people will read.

![Planned work being edited, with the preview](art/write.webp)

### Tell about a trouble

A trouble has updates, so people read what happened since.

![A trouble with three updates in the preview](art/trouble.webp)

### Add an update

Say where things stand and add a sentence.

![The card to add an update](art/update.webp)

### Set up the status page

Choose the nodes guests see and the name they read for each.

![The tab Status page with one node](art/admin-status.webp)

### Change the settings

Where the line stands, what happens when a node stops answering, how fast emails go out and who may write.

![The tab Settings](art/settings.webp)

### Let others write

People the owner names get the page Write news.

![The page Write news of a person who is not an administrator](art/writer.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The page News in Arabic, laid out right to left"> <img src="art/phone.webp" width="26%" alt="The page News on a phone">

## Install

You need Pterodactyl v2.

**In the panel.** Download the `.pteroext` file of the [newest release](https://github.com/byteprinthq/news/releases/latest). In the admin area open **Extensions**, press **Install**,
choose the file and tick **Enable after install**. For an update do the same with the newer file; the panel asks before it replaces the old one.

**With one press.** Our free page [Byteprint](https://github.com/byteprinthq/byteprint#install) in the admin area lists all our extensions, installs and updates them, and goes back when
you do not like a version. You bring it into the panel once.

**With one line.** [byp](https://github.com/byteprinthq/byteprint) is our free tool for the machine the panel runs on. It installs, updates and takes back:

    byp install https://github.com/byteprinthq/news

The panel's scheduler has to run (it does in the panel's own Docker image). Its queue worker asks the nodes. Emails need it too, and the mail settings of the panel.

Until News is in use it runs nothing on that schedule: the nodes are asked once there is a note, or once the settings were saved, a writer was added or a node
was chosen for the status page.

## Settings

Admin, News:

| Setting | Default | What it does |
|---|---|---|
| Where the line stands | in the bar at the top | Where there is no room for it, on a phone or in a theme with another bar, it stands at the lower edge |
| When a node does not answer | write a draft | Or publish a note at once, or do nothing |
| Minutes without an answer | 5 | How long to wait before that, 2 to 60 |
| Emails per minute | 30 | Mail providers block who sends too many at once |
| Status page for guests | off | Its address is `/status` on your panel |
| A sentence of yours | empty | Stands at the top of the status page, in each language |
| Nodes on the page | none | Which nodes guests see, in which order and under which name |

## The status page

- `/status` for people, `/status/feed.atom` for feed readers, `/status/status.json` for programs. `?lang=de` picks a language, else the browser's is taken.
- Guests read only notes for everybody (everywhere, on the server list, on the sign-in page), and only where you marked them. A note for certain servers,
  nodes, eggs or for administrators never gets there, whatever its switches say: this is looked at when it is saved and again when the page is made.
- The JSON says what the page shows: for each node you chose its name, its state and, for each of 90 days, `day`, `percent` (minutes with an answer out of all
  minutes counted), `missed` (minutes without an answer) and `work` (minutes of planned work). So everybody can count how long a node was away on which day.
  If you do not want that, do not show the node.
- A name that looks like an address is refused, so the page does not tell where a node is.
- Once a minute the panel asks every node for its state, all at the same time, five seconds at most. Only a good answer counts: a node that refuses
  the panel's key (401, 403), does not know the address (404) or fails (500) is not one the panel can work with. Kept is one small row for each node and day,
  for 90 days. Minutes of planned work do not count as missed.
- The page has no scripts and sets no cookies. The panel keeps it for 30 seconds, and a cache in front of the panel may do the same, so many visitors cost
  little. The panel lets one address ask its open pages 120 times a minute.
- "Answered" means that the panel reached the node. It says nothing about a single game server on it, nor about the way from a visitor to the node.
- The page lies on the panel. When the panel itself is down, so is the page.

## Through Zrzur

With [Zrzur Bot](https://github.com/zrzur), people choose under Notifications whether notes reach them through Zrzur, by e-mail, both or not at all. A note with the mail tick goes where the person chose, at the same pace as letters. Planned work and troubles without the tick, and the good end of a trouble, are sent through Zrzur only. Public notes and node troubles can also be told in a room through the rules of the administrator. A repeating work note is announced once, not at every turn. Without Zrzur Bot nothing changes.

## Rights

Administrators write notes. Under Settings you can name other people who may: they get the page "Write news" in their account, and nothing else of the admin area.
They write for everybody, or for the servers they own or share and the nodes and eggs of those; when they search, they find only these, from two letters on. Notes
for administrators, and notes for servers, nodes or eggs that are not theirs, are not in their list and cannot be opened, changed or ended by them. The settings, the status page and the list of writers are for administrators only.

Guests see what is marked for the sign-in page or the status page, and nothing else. A note for administrators can never be marked for guests.

Text is never run as code: notes know paragraphs, lists, **bold**, *italic*, `code` and links with `http` or `https`. Everything written, changed or removed
is in the panel's activity log.

## Limits

- The fields for date and time are the browser's own and look the way the browser is set. The date stands below again in the language of the panel.
- Somebody with the panel open sees a new note within about two minutes, or when they come back to the window.
- Repeats are every day, week or month. There is no "first Sunday of the month".
- Times on the status page are in the time zone of the panel, because the page has no scripts. In the panel everybody reads their own time.
- When nearly all nodes (at least two, and four of five) stop at about the same time, it may be the panel that has no network. Then there is only one draft that says
  so, also with "publish a note at once". With a single node nobody can tell the difference. The bars of the status page do count those minutes as missed.
- Emails go out once for a note, not for its updates. Whoever switched them off, or a note that was solved or taken back in the meantime, gets none. An address that
  fails is tried three times, then the list of notes says how many were not delivered. If the panel stops in the very moment a letter leaves, it is not sent again.
- On the sign-in page a closed note is remembered in that browser only.

## With Plans

With the extension [Plans](https://github.com/byteprinthq/plans) you can close News for some eggs or servers. Notes written for servers, nodes or eggs are then not
shown beside these servers in the list or on their pages; on the page News they can still be read. Notes for everybody are shown as before. Without Plans nothing
changes.

## What leaves your panel

Emails, through the mail settings of the panel and only for notes where you switched them on. Otherwise nothing: the extension talks to your own nodes only. The key of a node goes along, as with every question of the panel, so its certificate is always checked: a node
with `https` and a certificate nobody signed counts as not answering.

## Remove it

    byp remove news

Notes, measurements and settings are deleted with it. When you switched it off first, the panel does not tell it that it is being removed. Then its tables stay:
switch it on again before you remove it, or delete by hand `newsx_days`, `newsx_nodes`, `newsx_people`, `newsx_letters`, `newsx_seen`, `newsx_updates` and
`newsx_notes`, in this order, and in `migrations` the rows that end in `create_newsx_tables` and `add_newsx_letter_state`. The entries in the activity log stay,
they belong to the panel. Switched off, it shows nothing, measures nothing and keeps its notes.

## Build it yourself

    byp dev

Tests: `node tests/markdown.mjs` needs nothing. `tests/units.php` and `tests/rules.php` run inside a test panel; their first lines say how. Not on a panel people
use: the second one changes settings for a moment.

## Made by Zrzur

This is part of [Byteprint](https://github.com/byteprinthq), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.
