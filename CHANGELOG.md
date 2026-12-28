# Changelog

All notable changes to BioHop are listed here, written for the people who use it. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) with one addition: every release has a short title, and every item starts with the page or part of the app it concerns in bold. The /changelog page of the app shows these releases; it is built from this file by scripts/build-changelog.py.

## [Unreleased]

## [1.9.0] - 2026-12-29 - A calmer editor, readable themes, and cleaner photos

### Added

- **Editor, Profile.** A profile picture can be removed, not only replaced.
- **Installing BioHop.** A command downloads the file that says which country a visitor is in, and it is kept up to date every week. Behind Cloudflare it is not needed.
- **Page addresses.** The address of a page you delete or rename is kept for you for 90 days. Nobody else can take it in that time, and you can use it again yourself.
- **Editor, link rules.** Rules with hours have a time zone you can see and change. New rules start with the time zone of your browser.
- **Editor, Settings.** "Page address" is now a card where you can change the address of a page.
- **Uploads.** An account can store 200 MB of pictures, audio and PDF files. If you already have more, you keep everything and My pages shows how much you use. Near the limit you can remove files that are on no page and in no saved version.
- **Imperium, settings.** The megabytes per account and the daily removal of unused files can be changed there. The daily check only reports until you switch the removal on. Removed files can be put back for 14 days.

### Changed

- **Security updates.** The parts that check e-mail addresses and clean HTML are on their newest versions, which close faults found in December.
- **Safety check.** Addresses of multicast networks and of IPv6 ranges that are not part of the public internet are refused.
- **Installing BioHop.** TURNSTILE_ENABLED=false runs the public forms without the robot check; the limits per hour stay. A public server that has no keys and did not switch the check off says so on the form instead of refusing every message without a reason. The installer sets this for you.
- **Page not found.** The search box is gone; it led to a list that has no search.
- **Copied pages.** The mark behind the title of a copy is in your language, and icons on your page carry the right brand names for screen readers.
- **Themes.** In Sunset, Retro, Ocean, Modern and Forest the text and button colours changed so they can be read; the backgrounds stayed the same. The line at the bottom of a page and the small text in blocks are no longer paler than the rest, in every theme. Colours you chose yourself stay as they are.
- **Home, Features and Help.** They now say what BioHop really has: 17 themes, not "20+". Custom CSS and code snippets are no longer promised, because the editor has no field for them. Pages that have them keep them. Help also explains Linktree import, undoing a change, sign-up forms and changing an address. The pictures on Features show today's screens.
- **Privacy page.** It says that no location service gets a visitor's IP address, what a sign-up form keeps and for how long, and which cookie a click sets.
- **Every language.** BioHop speaks to you in one way everywhere: "kamu" in Indonesian, "du" in German. The Indonesian privacy and terms pages stay formal.
- **Forms, every language.** The message under a field you still have to fix is now in your language and calls the field what the page calls it, for example "Page address" instead of "slug". This covers new pages, imports, reports, the forms on your page and what the editor refuses to save. These messages were in English in all nine languages.
- **A file that is too large.** An upload larger than the server takes now says so in your language, in the editor and on other forms. Before, it was an English error.
- **Visitor addresses.** The IP address of a visitor no longer goes to a location service on the internet. The country comes from Cloudflare or from a file on the server. Whoever runs BioHop can switch single services on by name; all are off. The setting GEOIP_WEB_PROVIDERS is gone.
- **Editor, link rules.** Hours used to run in UTC while the text said "your time zone". Rules you already have keep running in UTC, the editor says so, and you can pick your own zone.
- **Editor, short links.** When LinkHop asks to wait, the editor says so and tells you when to try again. The key BioHop uses for LinkHop does not count toward your ten API keys, and BioHop makes a new one if you revoke it.
- **Statistics.** A visitor gets a different code every day, so visits cannot be followed from one day to the next. Your numbers do not change.
- **Audio and PDF blocks.** Files up to the size the editor names (12 MB for audio, 15 MB for PDF) are accepted again.
- **Verified check.** A copy of a page no longer gets the check, and bringing back an old version neither adds nor removes it.
- **Moderation.** An account that the automatic check suspends is suspended in all HOP apps at once. Accounts of moderators and administrators are left for a person to look at.
- **Safety check.** Every address a block or page can send a visitor to is checked when you save and again every day: link rules, app stores, product variants, embeds, links inside a text, social links, the floating button, the footer link and the address used while a page is unpublished. The daily check used to read only the main address of a block and the social links.
- **Imperium, findings.** Dismissing a finding covers the addresses and signals it was about. An address added later is checked again. A domain on the block list and child abuse material are never skipped, so take a domain off the block list to allow it.
- **Uploads.** Uploading a file needs a verified e-mail address, as saving a page already did, and an account can send 120 files in ten minutes.

### Fixed

- **Signing out.** When you change your password or e-mail address, the window you do it in stays signed in on a server where BioHop and the hub share a database. A sign-out that reaches BioHop late no longer ends a sign-in you made after it.
- **Viber.** A Viber number can be used as an icon or a button on a page. The editor offered Viber, and then every number was refused.
- **Counts.** In Brazilian Portuguese the word after a number is plural where it should be, and the messages after an import from Linktree also fit a single link.
- **Menu on a phone.** The closed menu is out of reach of the Tab key. When it opens, the keyboard goes into it, and back to the menu button when it closes.
- **Installing BioHop.** start.sh stops with a message when a BioHop from before still answers, so there is never a second worker and scheduler. The installer no longer takes a hub with many commands for one that is too old.
- **Your own server: contact.** The contact, privacy and terms pages show your own support address (SUPPORT_EMAIL, or else the sender address) and not the one of hel.ink.
- **Your own server: the other apps.** NoteHop, FileHop, PayHop, LinkHop and PixelHop show up in the app switcher once they are installed next to BioHop, Imperium shows up for admins, and "Shorten this URL" uses the LinkHop of your server. Before, the installer switched them off. Signing out also goes past the added apps.
- **Signing out.** A page you had begun in the setup steps no longer appears for the next person who signs in on the same tab, and the list of names from a sign-up form is no longer kept by the browser after you download it.
- **Installing and removing BioHop.** Commands the scripts print for copying also work when the folder has a space in its name. The scripts say so when a BioHop from before still runs. Removing everything leaves your own files in the backups folder, uploads on another disk and a database that lies in the BioHop folder, and says that they stay.
- **Share this page.** The e-mail button writes spaces in the subject as spaces, not as plus signs.
- **Self-hosting.** A BioHop on a plain http address in your own network no longer writes https into its links. The installer, the update and the removal change the line of a setting that is in use, not a comment above it that starts with the same word.
- **Small text.** Grey text, labels and coloured hints in the editor, on My pages, in the statistics and on the pages for a password, an age check or a PIN are dark enough to read, or light enough in the dark theme.
- **Sign-up form on a page.** The message about a field you still have to fix stands under that field, screen readers read it out, and what you typed stays when you sent too often.
- **Using the keyboard.** The frame that shows where you are is one clear line now, in every colour theme, on public pages of every theme and in the high contrast mode. Before, it was too pale to see on many buttons. The dialog to share a page keeps the keyboard inside, closes with Escape and brings you back to its button.
- **Page address.** Two people who take the same address at the same moment no longer see an error page; the second one reads that it is taken. An address with an accent or a space at the end no longer opens somebody else's page.
- **Your page.** A text without words, a goal without a target and a contact card without details no longer show visitors an empty box. The editor asks for them when you save.
- **New page.** When a link or a social address is refused, the wizard goes back to that step, names the link and marks its field.
- **An own server without https.** On a home network, for example at http://192.168.1.20:8002, the pages have their styles and scripts. The browser was told to fetch them over https, so the pages were bare text.
- **Every language.** The message for a reserved page address and the lines about the other HOP apps on the About page are translated.
- **New page.** What you say the page is for now really picks the starting look, and the phone next to it shows it. Every choice gave the same colours before.
- **Text blocks and questions on dark or colourful pages.** Light letters now get a dark box. They stood on a nearly white one, so a text block in Sunset, Ocean, Modern or Forest and an open question in any dark theme could not be read. A countdown keeps its coloured box in every theme, and the button on a contact card has the colour of your other buttons.
- **Editor, archiving and uploading.** Your last change to a block is saved before it goes to the archive, and "Blocks archived" counts only the blocks that really were. A file that arrives after you opened another block no longer lands in that one.
- **Editor, a page open in two tabs.** A block that you also changed in the other tab is no longer overwritten without a word: you choose which version stays. A block that was deleted or archived in the other tab is named and no longer stops every later save.
- **Editor, slow or broken connection.** Nothing you change gets lost any more. A new block you edit or delete while it is still being saved stays edited or deleted, and is never made twice. Without a connection the editor says so in your language, keeps your changes and saves them by itself once the connection is back.
- **Editor, buttons for a platform.** A phone or SMS button can be saved again: the editor refused the number it had just accepted. Addresses BioHop did not know are accepted too, for example WhatsApp groups and channels, threads.com, Amazon shops in every country, and short links such as amzn.to, pin.it and lin.ee.
- **Statistics of a page.** "Where they came from" counts every click of the period. It stopped at the newest 3,000. The percentages under top links and top countries are shares of all clicks; before, they were shares of the ten rows shown. The chart and the lists are now about the same days. Numbers and dates follow your language here and on the list of your pages.
- **Counting visits and clicks.** A chat app or a monitor that only asks for the headers of a page or a link is no longer counted as a visitor.
- **Pictures you upload.** Every picture now loses the GPS position, the camera data and other notes in the file before it is stored. A small picture that BioHop kept as you sent it, an animated GIF and a QR logo still had them, so anybody could read where a phone photo was taken. Pictures that are already online are cleaned with the command bio:strip-picture-data.
- **Photos taken sideways.** They stand upright on every server, also on one without PHP's exif extension, and mirrored photos too.
- **Running install.sh again on your own server.** It keeps the name, the port, the address, the hub and the database, unless you give a flag. Before, install.sh --yes on a BioHop that belonged to a hub installed a second, empty hub and connected BioHop to that one, so people could no longer reach their pages. An option without its value gets a clear message, and the check at the start now also looks for the PHP extensions gd and intl, which the packages need.
- **Trying BioHop with start.sh.** Uploads have the same limits as on a real server (10 MB for a picture in a block). They stopped at 2 MB.
- **Removing BioHop from your own server.** uninstall.sh --purge no longer says that it deletes the database file. That file is the hub's, and it was never deleted. Older copies of .env, which hold the same secrets, are deleted now. The .gitignore files in the storage folders stay, so update.sh still works afterwards.
- **Running it yourself, one database for several apps.** The hub, LinkHop and BioHop took jobs from the same queue, so BioHop could take a message of the hub that it cannot read, and the message was lost. BioHop has its own queue now ("biohop", DB_QUEUE), and takes over what still waits in the old one. If your worker runs with --queue=default, change that to --queue=biohop.
- **Imperium, restoring an account.** Restoring an account the automatic check had suspended now works in every HOP app, and its pages are online again. It only worked in the apps that share a database with the hub, and the pages stayed offline.
- **Pages a moderator removed.** The address of such a page is closed to everybody for 90 days. It was free at once, so somebody else could take it and catch the visitors of the old page.
- **Form webhooks, product details and Linktree import.** An address on a private network can no longer be reached in roundabout ways: shared address space (100.64.0.0/10), test networks and IPv6 addresses that carry a private IPv4 address are refused too.
- **Features.** The label of the button "Create your bio" can be read again. It was violet on violet.
- **Editor, page name.** The name and address of the page stay readable on narrow laptop windows. The buttons beside them used to push both away.
- **Forms on your page.** What a visitor still has to fix is shown in the text colour of the block. It was pale pink, which nobody could read on a light block.
- **Tracking on a page.** Google Analytics also counts visitors from Europe who allowed it. The page's own security rules blocked Google's regional addresses.
- **Editor, saving.** An emptied colour or option goes back to its default, and a date far in the future or a very long custom CSS is refused with a message. These saves used to fail with a server error.
- **Statistics.** Clicks from portable media players are counted.
- **Statistics.** The page says which numbers count since the page was made and which cover the last 7 or 30 days. Country names and dates are in your language, and a block without a title is called by its kind.
- **Product block, fetching details.** Prices, names and pictures are found on more shops. One wrong address no longer stops everybody from fetching from that shop for ten minutes.
- **Tracking question on a page.** A visitor's answer holds for the trackers it was given for. When the owner adds another one, the visitor is asked again.
- **Wizard.** The preview shows the name a link will really get, and an expired session is explained.
- **Editor, "too many requests".** The message is in your language and says how many seconds to wait. The PixelHop button no longer disappears after it.
- **Statistics.** A click counts even when the browser sends a very long or broken address of the page it came from.
- **Public page.** A link button without an address is no longer shown. The editor marks such a block with "No address yet" and refuses to add a new one without an address.
- **Wizard, new page, import and rename.** An address that is too short is refused as soon as you type it, with the number of characters it needs.
- **Editor, Versions.** Bringing back a version also brings back its pictures. They used to be deleted as soon as the page stopped using them.
- **Editor, Build tab.** A closed collection moves together with its blocks. A new collection stays open after it is saved, and one that takes in another block opens, so no block disappears from the list.
- **Linktree import.** Titles with quotes and special characters come over correctly, a file that is not a picture is refused, and the import stops at the number of blocks a page can have and tells you.
- **Wizard and Linktree import.** When the connection breaks off halfway, no half-finished page stays behind.
- **Deleting a page or an account.** Cover, share picture, favicon and wallpaper are deleted too, unless a copy of the page still uses them.
- **Editor, uploads.** A picture that is too large is refused with the real limit in every place where you can upload one.
- **Goal bar.** The preview shows units such as "pcs" the way the page does, and no longer as a currency.
- **My pages.** The greeting follows the clock of your device.
- **Pictures and files.** A picture that a page still uses is never deleted, wherever it is used. Saving a page could delete its QR code logo or a carousel picture, also when a copy of the page used the same file.
- **Sign-up forms.** After sending the form, the visitor sees the thank-you message, or what needs to be corrected. Both could get lost on hel.ink.
- **Pages with a password or content warning.** A click on a block opens it right away. Before, the visitor saw the password or the warning a second time.
- **Editor, Privacy.** Password protection switches on once you type a password, and the editor says so until then. It could be on without a password while the page stayed open to everybody.
- **Share window.** "Save QR" works again.
- **Editor.** The switches keep their shape on a phone.
- **Editor, new blocks.** Animations you choose for a new block are kept at the first save.
- **Payment block.** An amount that cannot be used says exactly why, for example that Solana takes at most 9 decimals, and the editor shows the amount when it is rounded. The rules are the same as in PayHop.
- **Editor, wizard and statistics.** Every label, message, dialog and hint is in your language. Many were only in English.
- **Editor, commands.** "Toggle dark mode" works in every language, not only in English.
- **Search engines.** A page with a password is no longer listed in the sitemap.
- **Reports.** A report about a page stays with that page when its address changes.
- **Limits and bans on IPv6.** Password tries, form entries, abuse reports and bans now count a whole IPv6 connection (its /64). Before, one connection could use a new address for every try. Bans that already exist cover the connection they were made for. Nothing changes for IPv4.
- **Editor, imports and lookups.** Moving blocks around, fetching a product and importing a page each have their own limit now. They shared one counter, so sorting your blocks could stop an import with "Too many requests".
- **Polls and forms.** Votes and entries are counted per page, so a busy page no longer uses up a visitor's tries on another one. One network can add at most 100 votes to a poll and 50 entries to a form in a day. Until now a visitor could vote again and again by changing the name of the browser, and one address could fill a form in a week. A full form says so on the Manage page and in the editor.
- **Blocks and pages a moderator switched off.** A block a moderator switched off stays off: the editor, the Manage page, an older version, a copy of the page, the wizard and an import cannot bring it back, and its address or text cannot be used again in another block of the same account. A page marked as adult or sensitive by a moderator keeps that warning; you can raise it, not lower it. My pages and the editor say what was switched off and why. What you switch off yourself is still yours to switch on.
- **Pages a moderator took down.** Such a page no longer sends its visitors to the address set under "While unpublished, send visitors to".
- **Imperium.** Enabling a block or publishing a page gives back what the owner had: a block or page the owner had off before the moderator stepped in stays off. Blocks switched off by a moderator are never deleted by the cleanup after 30 days.
- **Uploads.** Files of a deleted account are removed also when its pages were gone before BioHop heard about it. A picture named only in custom CSS or an HTML block is no longer deleted together with another block that used it.

## [1.8.0] - 2026-12-27 - A friendlier wizard and real editors for every block

The setup wizard ends with colours and themes, and video, spacer and divider blocks can now be edited properly.

### Added

- **Wizard, last step.** Pick colours or one of eight themes, and the shape of your picture. Goal, platforms and links each have Skip, and your answers stay when you refresh the page.
- **Video, spacer and divider blocks.** Each has its own editor now: a video address (YouTube or Vimeo), a height for the spacer, which is now drawn on the page, and a style for the divider (line, dots or space only). The block editor names what it edits, for example "Edit YouTube video".
- **"No access" page.** It has the same look as "Page not found" and a way back to your pages.

### Changed

- **Editor, Build tab.** Collections start closed, with "Show 13 blocks" under the name. A collection you open stays open in this browser, and a collection opens by itself when you move, drop or add a block into it. A collection with many blocks used to push the rest of the list off the screen.
- **Page addresses.** An address can contain hyphens (kopi-senja), with the same rules as LinkHop, and a refused address says why in plain words.
- **Prices.** Prices show their currency and thousands separators, so rupiah always reads "Rp 65.000". The goal bar reads "Rp 7.500.000 of Rp 20.000.000".
- **Password, content warning and not found pages.** These pages share one look: the page's picture and name, one button colour and "Powered by BioHop". The password page is translated and its Show button works.
- **Collections.** The editor and the public page show where a collection ends, and a carousel inside a grid collection takes the whole row.
- **My pages.** A page a moderator switched off says so and has no Duplicate button.
- **Family row.** The sidebar and the footer say "Part of HEL.ink" and lead to this install's own hub (hel.ink on the public family). The HOP ID mark next to it now comes from the copy inside BioHop, so it no longer shows as a broken picture when hel.ink cannot be reached. The row used the old name, always linked to hel.ink, and had an empty mark on self-hosted installs.
- **Installing.** install.sh asks whether to join an existing HOP hub or to install the HOP hub together with BioHop, and lets you pick other apps. Installing BioHop on its own is no longer offered, and a clear message explains why. BioHop adds itself to the hub (php artisan hop:app-add), so it receives account events, and to family.list. When the hub runs on the same computer, BioHop takes the hub's database settings, and if the database is not the hub's, the installer stops with a clear message instead of reporting success. BioHop no longer needs LinkHop, because the hub now creates the shared moderation tables. uninstall.sh takes BioHop off the hub.

### Fixed

- **My pages.** The "maximum number of pages" message and the Delete button are in your language. Before, they stayed in English.
- **Wizard, profile picture.** When the wizard refuses your picture (too many pixels), it no longer makes the page anyway without the picture. You can pick a smaller picture and press "Create my page" again with the same address.
- **Picture uploads on servers with PHP's default settings.** PHP refused every file over 2 MB before BioHop saw it. BioHop now brings its own limits (10 MB for a file) in public/.user.ini, so self-hosted installs with PHP-FPM need no change to php.ini.
- **Editor, profile picture and picture blocks.** A phone photo between 2 and 8 MB can be your profile picture again, and block pictures take up to 10 MB, the same limits the server has. The size message is in your language, and a refused upload says why instead of showing a code error. A picture you upload as a block no longer shows its file name (like IMG_2041.jpg) under it on your page.
- **Rounded picture.** The rounded profile picture saves again and shows rounded on the public page.
- **Anything after a page address.** An address such as /b/name/more answers "Page not found" with a 404, and the page title and the heading now agree.
- **Missing IP ban table.** BioHop no longer shows error 500 when the IP ban table is missing, which happens after an update that has not run its migrations yet.
- **Imperium.** The BioHop admin pages in Imperium load again on a hub that has its own APP_KEY. Every admin request used to fail with "500 The MAC is invalid". BioHop now reads the app secrets in the shared database with the hub's key (HOP_HUB_APP_KEY, which install.sh and update.sh copy from the hub's .env). When the key is missing, the signed request is refused instead of ending in a server error.
- **Public page, divider after a collection.** A line divider placed right after a collection no longer draws a second line under the collection's own end line.
- **Wizard, phone preview.** With a theme picked, the name and bio in the phone preview use the theme's own text colours, as the finished page does. On themes with see-through buttons (Ocean, Sunset, Forest, Galaxy, Midnight) the name was hard to read.

## [1.7.0] - 2026-11-16 - A Feedback link, and page reports reach the right queue

### Added

- **Dashboard, sidebar footer.** A new "Feedback" link sits right under "Help" and opens the HOP ID feedback form in a new tab, so what you were doing here stays open. Reason: you can now tell us about a problem or an idea from inside the app, without sending an email.
- **Public pages, footer.** The footer of the home page, Help, FAQ, Contact, About, Features, Status, Terms, Privacy and Changelog has the same "Feedback" link next to "Help". Reason: visitors who are not signed in can reach the form too. Your own bio pages do not get the link, because they are your pages, not ours.
- **Help and Contact pages.** One "Send feedback" link on each page opens the same form. Reason: these are the places where people look for a way to reach us.
- **Privacy page.** One sentence says that the Feedback link opens a form on the HOP ID site, that BioHop itself receives nothing from it, and points to the HOP ID privacy policy for what the form keeps and for how long. Reason: the form belongs to HOP ID, not to BioHop, so its rules are written there.
- **All nine languages.** The new words are translated into every language BioHop offers. Reason: the link should read naturally for everyone.
- **Report a bio page, moderators.** A report sent from the "Report a bio page" form now shows up in BioHop's list of reports in the HOP control panel, with the page, the reason and the e-mail address of the person who reported it. A moderator can mark it as being looked into, close it, or hide the page and close the report in one step. A page of the HOP owner is never hidden this way. Reason: reports used to land in the short link list under the wrong label, and nobody could act on the page from there.

### Changed

- **Report a bio page, messages.** The thank-you message and the two refusal messages of the form (security check failed, too many reports) now appear in your language like the rest of the form. Reason: they were always in English.

## [1.6.0] - 2026-11-16 - New bio pages start out of Google

### Added

- **Editor, new page notice.** After you create a page (with the guide, the plain form, an import or "duplicate"), the editor opens with a short notice that the page is not on Google yet, with a button that takes you to the switch. It shows once. Reason: a new page is now off by default and people should hear it at the moment they make the page.
- **Editor, adult and sensitive pages.** For a page marked adult or sensitive, the search engine switch is greyed out and off, with the reason next to it, and the server refuses to turn it on. Effect: such a page can never be offered to search engines, and an old adult or sensitive page that still said "yes" now shows "off" when you open it. Reason: these pages were already kept out of the sitemap, and now the setting says the same.

### Changed

- **Bio pages, search engines.** A new bio page is no longer offered to search engines at first. Its owner turns it on with the "Search engine indexing" switch in Settings, under Search & sharing. Pages that already exist keep the setting they have, so pages that are on Google stay there. A copy of a page counts as a new page and starts switched off. Reason: empty or purely promotional pages should not lower how much Google trusts the rest of hel.ink, and the owner of a page should choose to be found.
- **Editor, search engine switch.** The switch moved from Privacy to Search & sharing, next to the search title and description, and has a short explanation in all nine languages. Reason: that is where people look for it.


## [1.5.1] - 2026-11-16 - One address per bio page, thin pages out of search

### Changed

- **Public bio pages, search engines.** Every public page now names one official address (the lower case address on hel.ink), and link previews use the same address. The upper case address and the address with a slash at the end send visitors on to it. Effect: Google counts one page instead of four copies. Reason: the same page used to open under several addresses and Google had to guess.
- **Public bio pages, thin pages.** A page with fewer than 3 enabled blocks, a description shorter than 50 characters, or a finding of the automatic abuse check is no longer offered to search engines: it leaves the sitemap and tells search engines not to list it. Anyone with the link can still open it, and it joins the sitemap on its own once it is filled in. Reason: a few empty or promotional pages should not lower how much Google trusts the rest of hel.ink.

### Fixed

- **Link clicks, search engines.** The click addresses of a page (the ones that send visitors to your own links) are now closed to search engines. Effect: crawlers no longer follow them to outside sites. Reason: they only exist to count a click and pass the visitor on.
- **Public bio pages, link previews.** If the share picture or profile picture of a page is missing from storage, the preview shows the BioHop picture instead of a broken image. Reason: a deleted file left chat and social previews without a picture.
- **Public bio pages, description.** A page whose search description was left empty now shows its bio text as the description instead of an empty one. Reason: the empty description gave search results and previews no text.

## [1.5.0] - 2026-11-15 - Manage prices and goals without the editor

### Added

- **Manage page.** A new "Manage" entry in the menu opens one page with the products and goal bars of all your bio pages. Change the price, the old price, the stock, sold out, shown or hidden of a product, or the "so far", goal and unit of a goal bar, and save each row without opening the editor. Polls (votes per choice) and forms (number of entries, CSV download) are listed there to read. Effect: a quick price or stock change takes seconds, and the public page follows at once. If the same block was changed in the editor in the meantime, the row says so and saves nothing. Reason: opening the editor to change one number was slow.
- **Dashboard, announcement card.** The card at the top of the dashboard home now shows news from HOP, such as planned maintenance. One card at a time, it can be hidden for a week, and an urgent one stays until it is over. If the news cannot be reached, the dashboard shows no card and opens as fast as before. Reason: one place for news to all HOP apps.
- **Editor, Choose from PixelHop.** The "Choose from PixelHop" button now also appears for the page background, the share picture, a product picture and a block icon (where your PixelHop pictures are switched on). Effect: no need to download a picture and upload it again. Reason: it only worked for some places.
- **Editor, Quick Add image box.** A picture dropped on the image box is uploaded, as the box always said. Reason: the box promised drag and drop, but only clicking worked.
- **Dashboard, colours.** The bottom of the sidebar has three colour samples, Classic, Mist and Sand. Mist and Sand change the accent colour and the soft background and panel colours of your dashboard, and the choice is remembered and shared with the other HOP apps. Classic is the look you already know and does not change. Your public bio pages are never recoloured. Reason: one colour choice for the whole HOP family.
- **Dashboard, sidebar footer.** The footer links are Help, Terms, Privacy, Changelog, GitHub and Announcement, one under the other, followed by "Part of Hop Easy Link". On a phone they scroll together with the menu. Reason: every HOP app now has the same footer.

### Changed

- **Editor, product form.** The labels and hints of the product form are translated in all nine languages. Reason: they were English only.

### Removed

- **Editor, WhatsApp rotator.** The rotator block is gone, together with its notice on the dashboard. A page that still has an old one no longer shows it to visitors, and its owner can delete it from the block list. Reason: nobody uses it.

## [1.4.0] - 2026-11-14 - A calmer editor and dashboard

### Added

- **Editor, adding a block.** A "Back" button at the top of the new-block pop-up (also in the Text and Image pop-ups) returns to the list of block kinds. Effect: a wrong pick no longer means closing the pop-up and opening "Add block" again. Asked for after using the editor.
- **Dashboard, notice.** A card at the top of the dashboard tells members who still have a WhatsApp rotator block that the block is being retired. It can be hidden for a week, and it names the end date only once one is decided. Reason: owners need to know before the block goes away.
- **Editor, Settings tab.** The nine cards are grouped into four sections (Search & sharing, Privacy, Tools, Versions), and the search-engine preview sits next to the title and description on wide screens. A refused setting opens the section it belongs to. Reason: one long list of cards was hard to scan.

### Changed

- **Editor, block pop-up.** The pop-up is split into short sections (Content, Look, Schedule, Advanced). A section with nothing in it for that kind of block is not shown, and a divider or spacer has none. If saving is refused, the section that needs attention opens. Reason: one long form was hard to read, especially for links.
- **Editor, block picker.** There is one "Music" block for Spotify, SoundCloud, Apple Music and YouTube Music links, instead of separate Spotify and SoundCloud blocks, and the app store link, RSS feed and poll blocks are no longer offered. Pages that already have these blocks keep them and can still edit them. Reason: the picker was long and several kinds overlapped.
- **Editor, WhatsApp rotator.** No new rotator block can be made; blocks already on a page keep working and can be edited. Use a normal link block or a LinkHop link instead.
- **Editor, Socials tab.** The position choice is one row of two buttons, and each social icon is one short row. Effect: the list is shorter and easier to arrange.
- **Editor, Design tab.** A panel with little in it keeps a readable width on wide screens instead of stretching into an empty card, and the Footer section is gone (see the public pages item below).
- **Editor, Profile tab.** The picture shape choice is hidden, with a short note, for the Hero and Cutout headers, which do not use it. Your choice is kept if you switch back.
- **Dashboard, sidebar.** "Part of Hop Easy Link" moved to the bottom left of the sidebar. Reason: under the page content it landed in an odd place on long pages such as the editor.
- **Public pages for members.** For a signed-in member, the Back links on the information pages and the report page, the BioHop logo and the Dashboard button now lead to the BioHop dashboard instead of the home page or the HOP ID dashboard. Visitors who are not signed in still go to the home page.
- **Public bio pages.** The "Powered by BioHop" line is always shown, and the editor preview says the same. The switch for hiding it is gone, so pages that had hidden it show it again.

### Fixed

- **Editor, dragging blocks in two tabs.** When the page was changed in another tab, saving the new block order is now refused with a clear message in your language, instead of quietly replacing the other tab's changes. The editor now sends the page version it knows, which the server has been able to check since version 1.3.2.
- **Public pages, language list.** The language list in the header no longer runs off the right edge of a phone screen.

### Removed

- **Editor, link block.** The "Choose from NoteHop" button is gone, so a NoteHop note can no longer be connected to a page from the editor. Effect: fewer buttons in the link form; to write on a page, use the Text block. Links to notes that were added earlier keep working and can still be edited. Reason: the Text block already covers it and the button was rarely needed.

## [1.3.2] - 2026-11-14 - Safer saving of the block order

### Fixed

- **Editor, saving the block order.** Saving the order of your blocks is stricter on the server. It answers the same for a block that belongs to someone else and for one that does not exist, so block numbers of other pages cannot be guessed; it refuses a list that is too long, repeats a block, or carries a position outside the page's block limit; it saves the whole new order in one step or not at all; and it is rate-limited like the other editor actions. Nothing the editor sends is refused by this.
- **Block order everywhere.** Blocks that share the same position are always listed in the same order, in the editor, on the public page and in the API. Reason: before, the database could choose a different order each time.
- **Editor, two tabs.** When a request to save the order carries the page version it was made from, it is refused with "changed in another tab" if the page changed meanwhile, like saving the other fields. The editor sends it from version 1.4.0 on.
- **Editor, social icons.** An empty entry in the social icons list is refused on save and ignored when the page is read, so older data with an empty entry can no longer stop the editor from opening.

## [1.3.1] - 2026-11-12 - Dragging blocks works

### Fixed

- **Editor, dragging blocks.** Dragging a block now moves the block you drag. Before, a drag could move another block, or add an empty "Untitled" block after which no drag and no save worked until a reload. The new order is read from the blocks themselves after the drop, an error can no longer freeze dragging, the dragged block looks like a block, and a drag made while the order is being saved is saved too. The social icons list works the same way. Orders scrambled earlier are not repaired automatically; Settings > Versions can bring back an earlier one.
- **Editor, new blocks.** A block that was just added can be dragged at once, and the preview follows a drag. A move the list cannot apply refreshes the list and says so instead of staying silent; pressing Restore twice restores once; Archive removes the block you archived even if you dragged another one meanwhile.
- **Public pages with a warning or password.** A page with an age or content warning, or a password, opens after one confirmation and stays on the address the visitor came by. Before, the first confirmation was lost and the visitor ended up on the app's own address. The source of a QR or NFC visit is kept.
- **Editor, QR logo.** The QR logo in the Profile tab uploads (it always failed before), and the next save after it is no longer refused as "changed in another tab".
- **Editor, picture uploads.** Uploads of the cover, background, share picture, favicon and images say why a file was refused instead of "Failed to upload".
- **Editor, search fields.** Text typed in "Select existing link", the Add block search and the page password field no longer runs over the search icon.
- **Public pages, hero header.** The hero header fills the width of the page and of the editor preview instead of sitting to the left.

### Changed

- **Editor, upload buttons.** Upload buttons offer the file types they take: SVG only for custom block icons and the QR logo. Choosing an SVG somewhere else says so at once, in nine languages.
- **Theme and language.** The theme and the language are now shared with the other HOP apps, so a choice made in one app is the choice in the others. Public bio pages keep their own theme.
- **Search engines.** The home and information pages name one address per language, list the nine languages, share a picture preview, and the home page describes BioHop as a web application. Signed-in screens ask search engines to stay away. Reason: so each language of a page is found in search.

## [1.3.0] - 2026-11-12 - Receive payments, open apps

### Added

- **Editor and public pages, "Receive payment" block.** The page owner picks a payment method (PayPal.me, Cash App, Venmo, Solana Pay, UPI, EPC SEPA, PromptPay or VietQR), fills in its fields, and can set a fixed amount, let visitors type one, and add a note. The public page shows the payee, method, details and amount as text and draws the QR code in the visitor's browser; nothing is sent anywhere. Reason: owners asked for a simple way to get paid.
- **Public pages, app blocks.** On an iPhone, iPad or Android phone, a block that points to a well-known app (YouTube, WhatsApp, Telegram, TikTok and others) opens the app. On an iPhone without the app, the visitor is taken to the web address after a moment. Reason: links to apps used to open in the browser.

### Changed

- **Editor, payment block.** A payment block now refuses account details that do not have the right shape for their method, also when the request does not come from the editor. Saving other settings of a payment block keeps its stored payment details.

## [1.2.0] - 2026-11-11 - PayHop joins, safer contact files

### Added

- **Whole app, PayHop.** PayHop (pay.hel.ink) joins the family and is named in the FAQ, the home page and the official page in nine languages. "payhop" and "pay" cannot be used as page addresses.
- **Whole app, account check.** When you switch accounts at HOP ID, the old account no longer stays signed in here: the home page, the information pages and every signed-in page confirm with HOP ID every few minutes.
- **Changelog page.** The page can show a history built when the app is updated. Shared links to the information pages now show a preview picture and title.

### Changed

- **Home page.** The boxes are laid out by the shared family grid, the "Part of the HOP family" section and the BioHop logo (a small pixel page with three lines) are updated, and the family tiles sit in one calm row on wide screens.
- **Footer and sign-out.** Every app shows "Part of Hop Easy Link" as the first row of its footer, the footer no longer has a language row (the language menu in the top bar is the one place), and signing out brings you back to BioHop through HOP ID.

### Fixed

- **Public pages, contact card.** The "Save contact" file can no longer be tampered with through a name, number, e-mail or company containing special characters. Reason: before, a line break in a name could add extra fields to the file.
- **Editor, WhatsApp rotator form.** The form is translated in all nine languages.
- **Page addresses.** "filehop" cannot be used as a page address, like the names of the other HOP apps.
- **Changelog page.** The page lists every release again; it had been left out of date.

## [1.1.0] - 2026-11-10 - FileHop joins, link picker fixed

### Added

- **Whole app, FileHop.** FileHop (file.hel.ink) is named wherever BioHop lists its sibling apps, in all nine languages, and "filehop" cannot be used as a page address.
- **Editor, "Choose from NoteHop".** A link block can point to one of your public notes (off by default). Reason: owners wanted to share a note on their page.
- **Editor, "Choose from PixelHop".** A picture already uploaded to PixelHop can be picked for the image block, the carousel, the avatar, the cover and the favicon (off by default).
- **Public bio pages, speed.** Plain public pages can be served from the edge of the network to be faster, only for pages without a password, warning, form or poll, and only for visitors without a session.

### Security

- **Behind the scenes, picture and note pickers.** The calls to PixelHop and NoteHop can be signed with a secret of their own, so a leak on one of those servers can no longer be used to sign in here.
- **Links and warnings.** Links to a known phishing kit are recognised and refused, and the shared list of blocked domains is updated.
- **Encrypted note links.** Links to encrypted NoteHop notes are refused everywhere a page or block is saved, not only in address fields.

### Fixed

- **Editor, "Select existing link".** The list now shows your short links; it was always empty, and each search left one more access token behind. When LinkHop cannot be reached, it says so instead of "No links found".
- **Editor, translations.** The link picker and the link library are translated into the nine languages, their buttons work with the keyboard, and the spinner stands still with reduced motion.
- **Pages list, drafts.** A draft no longer links to its public address or QR code, which showed an error page.
- **Uploads.** Uploading a picture that is too large now says so instead of failing with an error.

### Changed

- **Dashboard.** Inputs, selects and buttons share one radius and one height, and controls are 44 pixels tall on touch screens and narrow windows.

## [1.0.0] - 2026-11-04 - BioHop becomes its own app

### Added

- **Whole app.** BioHop, the link-in-bio app of the HOP family, is split out of LinkHop: public pages at hel.ink/b/your-name, an editor at bio.hel.ink, themes, uploads and analytics. People sign in with HOP ID; there are no separate accounts.
- **Editor, blocks.** Many block kinds: links, shop products with variants and stock, collections, sign-up forms with entries you can download, polls, feeds, embeds, audio, PDF, picture carousel, status chip and floating button. Blocks can be scheduled, given a PIN, archived, and sent elsewhere by country, device or time of day.
- **Editor, new page.** "New bio page" is a short guided setup with a live phone, and a public Linktree page can be imported as a draft.
- **Editor, saving.** The editor saves by itself about a second after you stop typing and keeps versions you can restore.
- **Dashboard.** A greeting, clicks this week against last week, a setup checklist, analytics by page, link and source (QR code, NFC tag, installed web app), and a command palette (Ctrl/Cmd+K).
- **Public pages.** Content warnings (sensitive and adult), four header layouts, themes, wallpaper and a share picture. Privacy by default: no outside fonts or scripts, visitor addresses kept only as a coded value for 30 days, and trackers only after consent.
- **Languages and help.** The interface, the READMEs and the documentation site are in nine languages: English, Chinese, German, Indonesian, Japanese, Brazilian Portuguese, Spanish, French and Russian.
- **Hosting.** A one-command installer, updater and uninstaller for self-hosting.

### Changed

- **Editor, layout.** The editor is one page that scrolls normally with the preview beside it; on phones the preview opens as a full-screen sheet. Reason: the old fixed-height box was cramped.
- **Speed.** Public pages load their own small files, pictures are shrunk when uploaded, and a first-time reader of a plain page gets no session and no cookies.
- **Admin.** The admin pages moved to the HOP control panel (Imperium).

### Fixed

- **Public pages, files.** Pictures, icons, audio, PDFs and slides on a public page load again; they live on the app address while the page is on hel.ink.
- **Editor, uploads.** Uploaded background pictures, SVG icons, QR logos and thumbnails now save, and a block's custom icon is kept.
- **Editor, SEO.** Saving the search section no longer fails when an older, longer title is stored.
- **Editor, preview.** The preview scrolls on every browser and on touch.
- **Links.** A link to hel.ink or another HOP app is kept as typed instead of being wrapped in a short link.

### Security

- **Signing out.** Signing out at HOP ID now ends the session here too, even when BioHop was down at that moment, and a deleted account has its sessions and files removed.
- **Links.** Links to encrypted NoteHop notes are refused, and a suspended member is sent to the notice at HOP ID.
- **Feeds and webhooks.** The feed reader and the webhook sender connect only to addresses that were checked.

### Removed

- **Outside hosts.** Fonts, icons and scripts are no longer loaded from outside hosts; everything ships with the app.
