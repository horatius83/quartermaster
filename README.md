# Quartermaster

A small web app for running a tabletop RPG's economy. The DM keeps every player's pack and purse, opens shops with their own stock, and approves what players put in their carts.

- **DM:** run several campaigns side by side, each with its own party, stores and history; party dashboard, edit any character's inventory and coin, manage stores, who can shop in them, what each player pays there and which wares each player sees, keep an item catalog per system, approve or decline carts, accept, counter or reject players' offers to sell, answer players' requests, let a campaign's party share one purse and stash, and review the history of every pack and purse.
- **Players:** browse the shops the DM has opened to them, fill a cart, ask the party to chip in for what they can't afford alone, send it for approval, offer things from their pack for sale, write requests and comments to the DM, share items through the party stash, and see their own pack and its history.
- **Admin:** load each system's SRD gear and magic items into its catalog from the dashboard, add and delete DMs and other logins, and read the account log of every login added or deleted.

Plain PHP (8.1+) and MySQL/MariaDB. No framework and no Composer, so it runs on shared hosting such as Hostinger. [htmx](https://htmx.org) handles the in-page updates (quantity steppers, filters, cart, approvals). htmx and the fonts are served from `public/assets`, so pages load nothing from other sites. Their licences are alongside them, and they need to stay deployed with them.

## How money works

Everything is stored in copper pieces (1 gp = 10 sp = 100 cp) and shown as gp/sp/cp. Prices can be typed as `15 gp`, `5 sp`, `1 gp 5 sp`, or a bare number, which counts as gp.

Coin only changes hands when the DM approves a cart. Approving a cart:

1. checks that the purse (the party purse, if the campaign shares one) and the store's stock cover the cart, and for a cart pooled with the party, that each pledger's purse covers their pledge,
2. takes the coin (from each pledger, then the rest from the buyer, for a pooled cart),
3. lowers the stock (a blank stock count means unlimited),
4. stacks the items into the character's pack, with the notes their shelf line had.

All four steps happen in one transaction.

Before approving, the DM can change a cart line's quantity, or its price to settle a haggle. Each line on *Cart review* has an *at … each* field. A new price there changes what that line costs in this cart only, so the shelf keeps its price for everyone else. The field takes one price (`12 gp`, `1 gp 5 sp`), so "12 gp (was 15 gp)" is refused rather than added up. The line then shows the shelf price it was added at beside it, for the DM and for the player while the cart waits. Clearing the field puts the line back at that price. A haggled price stays when the DM changes the quantity. If the player withdraws the cart and changes a line, that line goes back to its shelf price, since the deal was for the lot the DM saw. The pack history records a haggled purchase with its price and the shelf's ("Bought at The Rusty Anvil, for 12 gp each (shelf price 15 gp)"). A cart keeps the prices it was filled at, so a shelf price changed later doesn't count as a haggle.

*Approve* pays for the cart as the DM's page shows it. If the cart changed since the page was loaded (the player withdrew and changed it, or the DM changed it in another tab), the approval is refused and the card shows the cart as it is now, to check and approve again.

A shelf line can have notes (up to 191 characters), such as which spell a level 1 spell scroll holds. The same item can be stocked more than once with different notes, and players see the notes on the shelf, in their cart and in their pack. Notes match exactly, so "Shield" and "shield" are two lines. Curly quotes are saved straight, though, so "Hunter’s Mark" typed on a phone is the same line as "Hunter's Mark". New notes make a line a different thing, so changing them takes the line out of open carts, like pulling it from the shelf, and waits until any cart sent to the DM that holds it is approved or declined. For a spell scroll (an item named like "Spell scroll (3rd level)", "Scroll, 3rd-level spell" or "Level 3 scroll"), typing in the stock form's *Notes* suggests the SRD spells a scroll of its level can hold. In 5e that's the level's spells first, then lower ones cast at it (cantrip scrolls get cantrips). In 3.5e a spell's level depends on who casts it, so it's the spells that are that level on any class or domain list, each with the lists that have it there (*Brd, Clr, Drd, Pal, Healing domain*). Pathfinder campaigns have no spell list yet, so their notes get no suggestions, and nor do notes edited on the shelf.

Picking an item in the stock form shows its catalog description, read-only, and fills in Price, Weight and Category from the catalog. Change any of them before *Add to shelf* to stock it at another price. Typing an item's catalog name in full does the same, except that it leaves alone a field you've changed yourself. Typing in the item field again takes out what was filled in straight away (Category included), so a quick *Add to shelf* never stocks one item at another's price, nor adds a new item to the catalog under another item's category, and a name the catalog doesn't have yet clears the description. The *Give an item* form on a character's pack (and *Add to the stash* on the *Party stash* page) shows the description and fills in Value, Weight and Category the same way, though as its note says, those only count for an item new to the catalog. Players see each ware's description on its card in the shop, and each item's in their pack and the party stash, under *About the …*. So does the DM, under *Player inventories* and on the *Party stash* page, where an open description stays open as − / + change the count.

## Prices and wares for each player

Every store charges everyone its shelf prices and shows everyone its whole shelf, until the DM says otherwise. *Who can shop here* works the same way for the whole store: everyone ticked means everyone, including characters who join later, and nobody ticked closes it to every player, without hiding it from the DM. A character who joins while the DM has the store's page open keeps the access, share and wares they had, since the page didn't show them.

- **What each player pays.** Next to each character under *Who can shop here* is the share of the shelf prices they pay there, 100% to begin with. Set it to 120 for a shopkeeper who marks a player up by a fifth, or 90 for a regular's tenth off, from 0 to 1,000, then *Save details*. Players see only their own prices, never the percentage or the shelf price, and their prices are worked out to the nearest copper (half a copper rounds up). An open cart takes the new prices straight away; a cart already sent to the DM keeps the prices it was sent at. A cart sent at other than 100% says so on its card (*Sent at 120% of shelf prices*), even after the DM changes the player's share.
- **Who sees a ware.** Each shelf line's *Seen by* lists who can see it, *Everyone* to begin with. Open it and untick players to keep the line out of their sight: it leaves their shelf, and their open carts too, like a line pulled from the shelf, though carts already sent to the DM keep it for the DM to decide. A player who withdraws a cart from the DM gets it back as an open cart would be now: without what the DM has since hidden from them or pulled from the shelf, and at their current share if it changed. A line whose price the DM haggled keeps that price, and a change of share doesn't touch it, until the player changes the line. The *shelf price* shown beside a haggled line is the one that player was charged, their share included. Nobody ticked hides it from every player. Ticking everyone again makes it *Everyone*, which includes characters who join the party later; a line shown to only some stays hidden from newcomers until the DM ticks them.

## Selling from a pack

Players sell from *My pack*: *Sell…* on a row asks how many and an asking price for the lot (the catalog's price for one is shown as a guide), with an optional note. The offer goes to the DM under *Sale offers*, with a badge in the sidebar, and nothing leaves the pack until it's sold. Items already on offer can't be offered again, and a player can withdraw an offer until the DM answers it. The DM can:

- **accept** the asking price, which takes the items from the pack and pays the coin into the purse, in one transaction. This works after a counter-offer too, for a DM who changes their mind;
- **counter-offer** another price, with a note. The offer goes back to the player, whose *My pack* link shows a badge until they answer. They accept (and the sale goes through at the DM's price) or declines (and keeps the items). Until they answer, the DM can change the counter-offer or take it back. If it changes while the player has the old one open, their *Accept* is refused rather than taking the new price unseen;
- **reject** it, with a note the player sees. The items stay in the pack.

A sale only goes through if the pack still holds the items, so a DM who has meanwhile removed or moved them is told to reject the offer instead. Sales are written to the pack history as *Sold*, one entry for the items and one for the coin, like purchases. Sold items leave the game; they don't go onto a shop's shelves. An open offer keeps its item in the catalog; once every offer for an item is settled, deleting the item from the catalog deletes those offers too, and the pack history still shows the sales.

## The party purse

A campaign can have its party share one purse and one stash of loot. The DM turns it on or off for each campaign under *Campaigns*, with *Share one purse* or *Stop sharing* under the party in the *Party* column.

- **Turning it on** pools every character's coin in the party purse. While it's on, all coin goes there and comes from there: approving a cart takes it from the party purse, and a sale pays into it. Characters' own purses stay empty, so the DM edits the coin on the *Party stash* page (the first pill under *Player inventories*) instead of on each pack.
- **The party stash** holds items any of the party can use. On *My pack*, *To party…* on a row puts some or all of a stack in the stash (not the items on offer to sell), and the *Party stash* list below takes them out into the pack. Anyone in the party can take anything. The DM can also add items to the stash, change counts, hand stacks to characters, and move a whole stack from a pack into it with *Move to… → Party stash*. To sell something from the stash, a player takes it into their pack first.
- **Turning it off** splits the party purse evenly between the party; coppers that don't divide go one each to the first characters in name order. Whatever is left in the stash stays there, out of the players' sight, for the DM to hand out from the *Party stash* page. The purse can't be turned off with coin in it and nobody to share it with.

Every movement is written to the pack history: coin pooled or split, items put in or taken out (one entry on each side, like a move between characters), and the stash's purchases and sales, which say whose cart or offer they were. The DM's *Pack history* has a *Party purse* pill for the purse and stash alone, and players see the party's entries, marked *Party*, among their own.

## Pooling coin for a purchase

In a campaign whose characters keep purses of their own, a player who can't afford a cart alone can ask the rest of the party to chip in. *Pool resources* under their cart asks everyone else in the party. While it asks, the player can't change the cart; *Stop asking the party* calls the pledges off and lets it change again. The DM's changes to the shelf still reach it, as they reach any open cart.

- **Asking.** Everyone else sees the ask at the top of *My pack*, with a badge on the link until they answer: who's buying, where, what, and for how much. Each pledges an amount or says *Not this time*, and can change their pledge or take it back until the cart goes to the DM. The pledge field starts at an equal share: the total split between the buyer and everyone who hasn't said no, rounded up to the copper, so it grows as people drop out. A pledge can't be more than its pledger holds, nor more than the cart still needs from the party.
- **Sending.** The buyer's cart lists each answer, the equal share, what the party has pledged and what's left for the buyer to pay, and picks up new answers every few seconds (not while the buyer is typing a note). *Send to DM for approval* works once the pledges and the buyer's purse cover the cart, and each pledger still holds what they pledged. Once it's sent, the ask leaves the others' packs. Withdrawing it from the DM brings it back to the party, pledges and all.
- **Approving.** Nobody's coin moves until the DM approves. *Cart review* shows what each pledger and the buyer would pay, and whether each purse covers it. Approving takes each pledge from its pledger and the rest from the buyer, in one transaction, and is refused if anyone's purse is short. If the DM cuts the cart so the pledges come to more than it costs, each pledger pays the total in proportion to their pledge (the odd coppers go one each to the first in name order) and the buyer pays nothing. A cart whose pledges changed since the DM's page showed it is refused, like one whose lines changed. The pack history records each pledger's part as *Chipped in for Wren Holloway's cart at The Rusty Anvil*, and the buyer's as paid "with 50 gp from the party".

A party that shares one purse doesn't need any of this: its carts are paid from the party purse, so there's no *Pool resources*, and starting to share calls off any pools under way.

## Requests to the DM

Players write to the DM from *Requests*: an item no shop stocks, a question, a comment, up to 2,000 characters, with the line breaks they type. Each goes to the DM under *Player requests*, with a badge in the sidebar and a list on the dashboard. The DM either replies (up to 1,000 characters), which closes the request and shows the reply to the player, or closes it without one, for things settled at the table. A player's *Requests* link shows a badge for each reply they haven't seen yet, until they open the page. Players can withdraw a request until the DM closes it, and can have 20 waiting at once. Requests belong to the character, so they go when the character leaves the party.

## Campaigns

One DM login can run several campaigns, and each DM sees only their own. Each campaign has its own party, stores, carts, party purse and pack history; the item catalog is shared by every campaign of the same system and by every DM, so each can stock the same gear at its own prices (see *Systems and the SRD items*). The DM picks the campaign at the top of the sidebar, and every DM page shows only that campaign. Start, rename and delete campaigns under *Campaigns*. A campaign can only be deleted once its characters, stores and party stash are gone.

A store can be copied into another of the DM's campaigns with *Copy store* on its page; the store itself stays as it is. If that campaign plays the same system, the copy gets the store's shelves too, with the same prices and stock counts. If it plays another system, these items mean nothing there, so the copy gets the store's name, kind and note with empty shelves. Either way the copy starts hidden and open to that whole party, for the DM to say who shops there before opening it. Carts, the list of who can shop in the store, what each player pays there and who sees each shelf line belong to this party, so they aren't copied: the copy and its shelves start open to everyone, at 100%.

Each player login belongs to one character, so it sees only that character's campaign. Someone playing in two campaigns gets a login for each.

## Systems and the SRD items

Each campaign plays one system, 5e, 3.5e, Pathfinder 1e or Pathfinder 2e. It's chosen when the campaign starts and can't be changed; a DM with no campaign yet is asked to start one before anything else. To fix a wrong choice, start another campaign and delete the empty one. (Campaigns from before systems can set theirs once: see upgrade 007.) To add a system, add it to `CAMPAIGN_RULESETS` in `app/lib/repo.php`.

Each catalog item belongs to one system, and its name only has to be unique within that system (the unique key is system + name), so the 5e and 3.5e Longswords are separate items with their own weight, price and description. A campaign only sees its own system's items and tags, in the catalog and in the give and stock forms, and a name typed there that's new is added to that system. Campaigns of the same system share its items, including other DMs' campaigns. The catalog shows 50 items a page, so a newly added item may land on another page: search for it to find it.

The admin's *Dashboard* has a card for each system with two buttons. *Load 5e SRD gear* and *Load 3.5e SRD gear* add that system's weapons, armor, ammunition, gear and tools from `app/data/srd-5e.php` or `app/data/srd-3.5e.php`. *Load 5e SRD magic items* and *Load 3.5e SRD magic items* add its magic items from `app/data/srd-5e-magic.php` or `app/data/srd-3.5e-magic.php`, so a DM who wants plain shops can have the gear without them. Each skips any name that system already has, so a DM's own prices and descriptions are never overwritten. Each says whether its items are loaded, partly loaded (and how many loading would add) or not loaded, counted from the names in the catalog. Once every name is there, its button is disabled; if someone deletes or renames one of the items, the button comes back and loading restores it. Loading also takes a few sentences that earlier versions of the data had (each pointing to a table the catalog doesn't include, listed in `SRD_STALE_TEXT`) out of descriptions already in the catalog, changing nothing else in them; while any are left, the button stays enabled and the card says so. Until a system's catalog has none of its SRD gear, its DMs' catalog page points them to the admin. Mounts aren't included. Because weapons have no damage columns, damage goes in the description and properties in the tags. Pathfinder has no items to load, so DMs add their own.

Magic items go in the *Magic Item* category, one row for each version that has its own price (each +1, +2 and +3 weapon, each belt of giant strength, each bag of holding type), and the catalog's 1,000-character descriptions hold the SRD's rules text, shortened where it runs longer. Weights are the SRD's where it gives one; magic weapons and armor weigh what their base item does, so they're listed at 0.

- **5e:** SRD 5.1 gives magic items a rarity but no price, so each is priced by rarity: common 100 gp, uncommon 500 gp, rare 5,000 gp, very rare 50,000 gp, legendary 200,000 gp. The one exception is the potion of healing, which the SRD's gear table prices at 50 gp. The rarity, the kind (*wondrous*, *potion*, *ring*, *weapon* and so on) and *attunement*, where it's needed, are tags. The artifact is left out.
- **3.5e:** every item the SRD's magic item tables price, plus the potions, oils and wands it lists and a scroll for each spell level, at the SRD's prices. Where an item's own entry and its table disagree on the price (the helm of underwater action, the periapt of health, the druid's vestment, the assassin's dagger), the table's is used: the tables are sorted by price, and its price is the one that fits. Tags give the kind and the SRD table it's rolled on (*minor*, *medium*, *major*). *Armor, +1*, *Weapon, +1* and the like are priced with the masterwork cost but without the base item's, which the DM adds. Epic, cursed and intelligent items and artifacts are left out. The tables' nonmagical items, masterwork weapons and armor of adamantine, mithral, darkwood, cold iron, alchemical silver and dragonhide (the mithral shirt, elven chain, dwarven plate and so on), load with the gear instead, at the tables' full prices. A catalog that loaded them as magic items before this shows its gear as *Needs tidying*: *Load 3.5e SRD gear* moves each one still in *Magic Item* to *Weapon* or *Armor*, gives it a weight if it had none, swaps the magic-table tags for the gear's (keeping any the DM added) and updates a description the DM hasn't changed. Its price stays. An item is only taken for the old SRD row while it still has all that row's tags (*minor*, *medium* or *major* among them), so one the DM moved to another category, or a magic item of their own by the same name, is left alone. The old rows are kept in `app/data/srd-3.5e-moved.php` to recognise them by.

The 5e data comes from SRD 5.1 (CC BY 4.0) by way of the [5e-bits database](https://github.com/5e-bits/5e-database), and the 3.5e data from the System Reference Document (Open Game License 1.0a); the 3.5e spell lists were taken from the SRD's class and domain lists on [d20srd.org](https://www.d20srd.org/). Both require notices, which are in `public/assets/srd-notices.txt` and linked from the DM sidebar and the foot of every player page. Keep that file deployed with the data.

## Logins and the admin

There are three kinds of login. The **admin** manages logins under *Users*: it adds DMs (or more admins), deletes any login except its own and the last admin, and hands a campaign, party and all, from one DM to another. It doesn't run campaigns, so if you're also a DM you keep a separate DM login. **DMs** add their players under *Party & logins*, each with a character.

Deleting a player leaves their character in the party without a login. A DM can only be deleted once their campaigns have no characters, stores or party stash (hand a campaign to another DM to keep it); their empty campaigns are deleted with them.

Admins and DMs change their own password under *Change password*. The admin can also reset a DM's password from *Users*, and DMs reset their players' under *Party & logins*. A new password signs that login out everywhere else.

Wrong passwords slow guessing down, at sign-in and on *Change password* alike. After 5 wrong tries for one name from one address, or 20 from one address in all, that address waits 15 minutes; a session guessing on *Change password* is signed out. An IPv6 connection is handed a whole /64 of addresses, so those count as one address. Guesses spread over many addresses are held back too: after 50 wrong tries for one name from anywhere, nobody can sign in under that name for 15 minutes, right password or not. Someone already signed in isn't paused by other people's mistakes, at a shared address or anywhere else. Each pause is written to the account log.

If you put the site behind a proxy or CDN such as Cloudflare, every visitor's address looks like the proxy's, so one person's wrong passwords would pause everyone. Set `client_ip_header` in `config.php` to the header holding the real address (`'HTTP_CF_CONNECTING_IP'` for Cloudflare). Leave it unset otherwise, since visitors could fake that header.

Every login added or deleted, every password changed or reset, and every campaign handed over is written to `user_log` with who did it, by the admin or by a DM managing their party. The passwords themselves are never recorded. The admin reads it under *Account log*.

A new install has no admin at first: `/setup` makes the first DM. Until an admin exists, DMs see *Create the admin account* in the sidebar. Use it once to make the admin login, then sign in with it.

## Pack history

Every change to a pack or purse is written to `inventory_log`: items the DM gives, − / + adjustments, removals, moves between characters (one entry on each side), cart purchases, and purse edits. Changes to a party purse and stash are written there too, with no character (`party` = 1). Each entry records who made it and when. Several clicks in the same direction on the same stack, within five minutes of the first, are folded into one entry; a − after a + starts a new one, so nothing is erased. Entries keep the character's name, so the history stays readable after a character leaves the party.

The DM sees it under *Pack history*, for the whole party, the party purse or one character. Players see only their own, under *History*, along with the party purse's while their campaign shares one.

## Upgrading an existing install

Older databases are brought up to date automatically on the first request after you deploy: the app runs whichever `app/sql/upgrade-*.sql` files the database is missing. Only one request upgrades at a time, and if an upgrade is interrupted, the next request finishes it.

- **001, pack history:** adds the history table. Safe to run again.
- **002, campaigns:** adds campaigns and moves your existing party, stores and history into one campaign. It's named from `campaign_name` in your `config.php` if that's set, otherwise "My Campaign"; rename it under *Campaigns*. After that `campaign_name` is no longer used and you can delete it from `config.php`.
- **003, admin:** adds the admin login and the account log, and gives every campaign an owning DM. Existing campaigns go to your oldest DM login. Afterwards, sign in as a DM and use *Create the admin account*. If you had more than one DM login, sign in as the admin and use *Hand over* under *Users* to give each campaign back to the DM who runs it. If the database had no DM login at all, `/setup` opens again and the DM it makes takes every campaign.

- **004, sign-in:** lets a new password sign that login out everywhere else, and adds the table that limits wrong passwords. Everyone has to sign in again once after this upgrade.
- **005, item tags:** adds the table for the tags DMs put on catalog items. Safe to run again.
- **006, rulesets:** gives items and campaigns a system and makes item names unique per system. Everything existing starts as 5e.
- **007, system choice:** lets each existing campaign set its real system once, under *Campaigns*, which copies the items that campaign uses (in its packs, on its shelves, in its carts and its history) into that system and moves the campaign to the copies. Catalog items it doesn't use stay 5e only, so re-add any you want. The 5e originals stay for campaigns that really are 5e; if none are, delete the leftovers from a 5e campaign's catalog should you ever start one. A name the chosen system already has means that item, so a pack holding it takes on that item's weight and description.
- **008, sales:** adds the table for players' offers to sell from their packs. Safe to run again.
- **009, stock notes:** gives shelf and cart lines notes, so a store can stock the same item more than once, each with its own notes (a level 1 spell scroll of each spell). Existing shelves and carts keep what they had, with no notes.
- **010, requests:** adds the table for players' requests to the DM. Safe to run again.
- **011, party purse:** lets a campaign share one purse and a stash of items between its party, and adds the stash's table. Every campaign starts with purses of their own, as before.
- **012, haggled prices:** lets the DM change a cart line's price for that cart alone, keeping the shelf price beside it. Existing carts keep their prices, with nothing marked as haggled.
- **013, store bias:** lets a store charge each character their own share of its prices, and show a shelf line to only some characters. Everything starts at 100% and seen by everyone, as before. It also fixes *Who can shop here* with nobody ticked, which used to leave a store open to everyone; stores with some players ticked keep their list.
- **014, pooled purchases:** lets a player ask their party to chip in for a cart, and adds the table for their pledges. Existing carts are paid for by their own player, as before.

If your database user can't change tables, import the missing files yourself through phpMyAdmin, in order. Import 002, 003, 004, 006, 007, 009, 011, 012, 013 and 014 only once each: unlike 001, 005, 008 and 010, a second import stops at the first column that already exists. (When the app runs it, it skips the changes that are already there.)

Before this version, saving a shelf line or catalog row priced at 1,000 gp or more could store it with its thousands dropped ("1,500 gp" saved as 500 gp), because the price field shows commas and they weren't read. Prices are read correctly now, but ones saved wrong before stay wrong. `php scripts/check-grouped-prices.php` lists shelf lines and SRD catalog items whose price is exactly what that would have left, and changes nothing; fix any it finds on the *Stores* or *Catalog* page.

## Deploying to Hostinger

1. **Create the database.** In hPanel go to *Databases → MySQL Databases* and create a database and user. Note the database name, username and password (Hostinger prefixes them with something like `u123456789_`).
2. **Load the schema.** Open phpMyAdmin for that database, choose *Import*, and upload `app/sql/schema.mysql.sql`.
3. **Upload the code.** Use either option.
   - **Git (simplest):** in hPanel use *Advanced → Git* to deploy this repository into `public_html`. The root `.htaccess` sends every request into `public/`, so `app/` and `.git` are never served.
   - **Manual (tidiest):** put the `app/` folder in your home directory, next to `public_html`, and put the *contents* of `public/` into `public_html`.
   - **On each release:** `.github/workflows/deploy.yml` uploads `app/` and `public/` over FTPS whenever a GitHub release is published, deploying the release's tag. It can also be run by hand from the *Actions* tab, with a dry run that only lists what would change. Set the FTP host, user and folders at the top of the workflow, and the password as the `FTP_PASSWORD` repository secret. It never uploads or deletes `app/config.php`.
4. **Configure.** In *File Manager*, copy `app/config.example.php` to `app/config.php` and fill in the database details. `config.php` is git-ignored, so redeploys won't overwrite it.
5. **PHP version.** Use PHP 8.1 or newer under *Advanced → PHP Configuration*. Make sure `pdo_mysql` is enabled; it is by default.
6. **Create the DM account.** Visit your site. The first visit goes to `/setup`, where you create the DM login and name your first campaign. After that, add players under *Party & logins*, and use *Create the admin account* in the sidebar to make the admin login that adds more DMs.

Use HTTPS, which Hostinger provides for free: session cookies are marked secure automatically when the site is served over HTTPS.

## Running locally

You don't need MySQL locally. Set `'driver' => 'sqlite'` in `app/config.php`, then:

```bash
cp app/config.example.php app/config.php   # then set driver => 'sqlite'
php scripts/seed-demo.php                  # optional: sample party, stores and catalog
php -S localhost:8000 -t public scripts/dev-router.php
```

Open http://localhost:8000. The demo logins are `admin` / `quartermaster`, `dm` / `dungeon123` and players `bryn`, `tamsin`, `oskar`, `wren` / `adventure`. The demo has a second, smaller campaign with one player, `sela` / `adventure`, so you can try switching. The seed script also works against MySQL, but only on an empty database.

## End-to-end tests

[Playwright](https://playwright.dev) drives the app in Chromium and Firefox to catch regressions: signing in and who can see what, the DM's pack editing, buying through a cart, selling from a pack, requests to the DM, pooling coin with the party, pack history, and keeping campaigns apart. Node is only needed for the tests; the app itself doesn't use it.

```bash
npm install
npx playwright install chromium
npm test
```

`npm test` runs just Chromium, which is quick enough to run while you work. `npm run test:firefox` runs just Firefox and `npm run test:all` runs both (`npx playwright install firefox` first); since `npm test` always includes Chromium, pick another browser with these rather than `npm test -- --project=firefox`. `npm run test:full` runs everything a pull request is checked with: both browsers in Docker, then the MySQL and MariaDB checks below, with any arguments after `--` going to Playwright. The *Tests* workflow (`.github/workflows/tests.yml`) runs that full suite on every pull request and on `main` after each merge, and keeps the traces of any failed test as a `test-results` artifact. `npm run test:docker` runs both browsers inside Microsoft's Playwright Linux image with PHP added (`tests/e2e/Dockerfile`), so you only need Docker and `npm install`: no PHP or browsers on the host. Use it where a browser won't run locally: Playwright's Firefox build fails to start on some Windows 11 machines with a "side-by-side configuration" error. Arguments after `--` go to Playwright, e.g. `npm run test:docker -- --project=firefox`. The first run downloads the image (about 2 GB).

The tests start PHP's built-in server on port 8099 (`QM_E2E_PORT` moves it) with `tests/e2e/config.php` (picked via the `QM_CONFIG` environment variable), which uses its own SQLite files in `/dev/shm` (memory-backed storage, so writes don't wait on the disk), or in the system temp folder where there's no `/dev/shm`. Your `app/config.php` and database are never touched. The demo seed is built once per run, and every test starts from a fresh copy of it, made by the test server's `/__test/reset` route (`tests/e2e/router.php`). Four workers run tests side by side (`QM_E2E_WORKERS` changes how many), each with a database of its own (`tests/e2e/test-db.php`), named by the server's port as well, so runs on different ports never share files. Requests that don't name their worker's database are refused rather than given another's. The test config hashes passwords at bcrypt's lowest cost, since PHP's default takes about 0.2 s per hash. Outside CI, a server already listening on the port is reused; if it is one left over from an older checkout, without the test routes, the run stops straight away and says so.

Those tests all use SQLite. `npm run test:mysql` checks the item tags, rulesets, sales, stock notes, requests, party purse, haggled prices, store bias and pooled purchases upgrades, the tags table, repricing and hiding wares in open and withdrawn carts, the most a biased price can come to, settling a sale, moving stacks through the party stash, pooled carts' pledges, the longest request, re-filing SRD items an earlier version misfiled, and the SRD data against throwaway MySQL and MariaDB containers (`tests/mysql/`), and needs only Docker.

PHP is found in this order: the `PHP` environment variable (the path to `php`), `php` on your PATH, then, on Windows, `wsl php`, so PHP installed inside WSL works with Node on Windows. With WSL's default networking, Windows reaches that server through a relay, and the odd browser request can fail with `net::ERR_ADDRESS_IN_USE`. Setting `networkingMode=mirrored` under `[wsl2]` in `%USERPROFILE%\.wslconfig`, then running `wsl --shutdown`, removes the relay. `npm run test:ui` opens Playwright's interactive runner, and `npm run test:report` shows the last HTML report.

## Project layout

```
public/            web root: index.php (routes), .htaccess, assets/ (CSS, JS, htmx, fonts)
app/bootstrap.php  loads config, libraries and handlers
app/lib/           db (PDO helpers), auth (sessions, CSRF), money, router, shared queries
app/handlers/      one file per area: auth, campaigns, party, inventory, stores, catalog, carts, sales, requests, player
app/views/         PHP templates; views/partials/ are the fragments htmx swaps in
app/sql/           schema.mysql.sql (production), schema.sqlite.sql (local dev), upgrade-*.sql for existing databases
app/data/          the SRD gear and magic items each system can load, and the spells suggested for each system's scrolls; their licence notices are in public/assets/srd-notices.txt
scripts/           seed-demo.php, dev-router.php, check-grouped-prices.php (finds prices saved without their thousands)
tests/e2e/         Playwright tests, their config.php and reset.php; playwright.config.ts sits at the root
tests/mysql/       checks of item tags, rulesets, sales, requests and the SRD data against real MySQL and MariaDB (npm run test:mysql)
```

## How htmx is used

Every page is rendered on the server. `<body hx-boost="true">` turns ordinary links and forms into partial page swaps. A link whose page redirects (*Player inventories* to the first pack, *Shops* to the first shop) gets a plain redirect, which is followed inside the swap; a form that redirects gets `HX-Redirect`, a full page load. Interactive bits post to small endpoints that return just the HTML fragment to replace:

| Interaction | Request | Swaps |
| --- | --- | --- |
| Pack quantity − / + | `POST /dm/inv/{id}/qty` | that table row, plus the carried-weight line (out-of-band) |
| Catalog pages | `GET /dm/catalog?page=…` | the table body and, out-of-band, the pager; the URL is pushed to history. Changing a filter goes back to page 1; saves and deletes stay on the page |
| Category filter chips | `GET /dm/inventory/{id}?cat=…` | the table body; the URL is pushed to history |
| Tag filter chips | `GET /shop/{id}?tag[]=…`, `GET /dm/catalog?tag[]=…` | the wares or the table body, showing items with every chosen tag; the URL is pushed to history |
| Give item / stock item | `POST …/give`, `…/stock` | the table body; the form resets |
| Item name suggestions | `GET /dm/catalog/suggest` | the `<datalist>` options |
| Spell suggestions for a scroll's notes | `GET /dm/stock/spells` | the list under the stock form's *Notes* |
| Inline notes, price and stock edits | `POST` on `change` | that row |
| Who sees a shelf line | `POST /dm/stock/{id}/viewers` on `change` | that row, its *Seen by* left open for the next tick |
| Inline catalog edits | `POST /dm/catalog/{id}` on `change` | that row, or the whole table if the edit takes it out of the filters; the tag filter fetches itself again if the tags in use changed |
| Add to cart, ± in cart, submit, withdraw, pool resources, stop asking | `POST /shop/…` | the cart panel |
| A cart asking the party checks for answers | `GET /shop/{id}` every 10 s, while the buyer isn't in the cart panel | the cart panel |
| Pack history “Show older” | `GET /dm/history?before=…`, `GET /history?before=…` | replaces the button row with the next 50 entries |
| Approve / decline / adjust cart | `POST /dm/carts/…` | that cart card, plus the sidebar badge |
| Accept / counter / reject an offer to sell | `POST /dm/sales/…` | that offer's card, plus the sidebar badge |
| Party stash − / +, give, remove; party purse | `POST /dm/stash/{id}/…`, `/dm/party-stash/…` | that row, the table body, or the purse form |
| Reply to / close a request | `POST /dm/requests/…` | that request's card, plus the sidebar badge |

A catalog row posts all its fields when one changes, so a row showing old values would save them over newer ones. Four things keep rows current: Back and Forward reload the page from the server (`hx-history="false"`), a row locks while it saves, all rows lock while the table redraws (`hx-disabled-elt`), and a redraw waits for saves in flight (`public/assets/app.js`). Don't use `hx-sync` with `queue` for this: htmx silently drops a queued request once the response before it has replaced its element. The shop also opts out of history snapshots, because they'd show an old cart and old stock counts.

Messages are sent as an `HX-Trigger: {"qm-toast": …}` header and shown by `public/assets/app.js`. Errors come back as a 200 status with `HX-Reswap: none` and an error toast, because htmx won't swap 4xx responses. The CSRF token is sent on every htmx request via `hx-headers` on `<body>`.

## Security notes

- Passwords are hashed with `password_hash`.
- Session IDs are regenerated on login.
- Every POST is CSRF-checked.
- All SQL uses prepared statements.
- All output is escaped with `e()`.
- Players can only see their own pack, history, carts, offers to sell and requests, their own campaign's party purse and stash while it shares one, the carts their party asks them to chip in for (who's buying, where, what and for how much), and only the stores the DM has opened to them and the shelf lines shown to them, at their own prices.

## License

Quartermaster's code is under the [MIT License](LICENSE). The SRD data in `app/data/srd-*.php` isn't: it keeps the licenses it was published with (CC BY 4.0 for SRD 5.1, the Open Game License 1.0a for the 3.5e SRD), as described in *Systems and the SRD items*.
