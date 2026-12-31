# WordPress with Advanced Custom Fields

A Docker Compose installation of **WordPress 7.2**, MariaDB, and **Advanced Custom Fields Free 6.8.10**. This repository contains the configuration and setup automation; a running site needs Docker or a PHP/database hosting service. GitHub Pages cannot run this installation.

Start with the [maintainer guide](docs/maintainer-guide.md) for the code map, data flow, homepage layout, and verification commands.

## Install the 17-site demo

Start with the existing seven-site local installation. The publication snapshot contains the article bodies and featured images separately from the code. Download `wordpress-publications.zip` from the handoff and leave it zipped.

```sh
sh bin/shared-content.sh publications ~/Downloads/wordpress-publications.zip
```

The command keeps the original six site IDs, moves their addresses to the [brand paths](docs/site-permalinks.md) and adds ten publications. It publishes 40 stories on each new site. You can run it again after an interruption. It skips completed articles, including any editorial changes. The original seven-site setup uses the short addresses until this command runs. Existing links to those addresses redirect after migration.

Use [Network Admin → Sites](http://localhost:8080/wp-admin/network/sites.php) to open each publication. Under **Posts**, the Original byline column identifies the published writer. The WordPress account that runs the import owns the local post. The original link appears in the post editor and below the article.

To check the links, bylines and downloaded photos against the snapshot, run `python3 tests/shared-content/publications.py ~/Downloads/wordpress-publications.zip`. Pass `--root http://localhost:PORT` for another port.

### Add the feature and guide collection

After installing the ten publications, download `wordpress-features-guides.zip` and leave it zipped. With Docker running, use the following commands from the repository root on macOS.

```sh
sh bin/shared-content.sh publications ~/Downloads/wordpress-features-guides.zip
open docs/publication-guide.html
```

The [publication guide](docs/publication-guide.html) explains what distinguishes each site and links to all 120 articles on the local demo and their original pages. The import adds six features and six guides per publication. It keeps each article’s original topic, permalink, byline and date. On MamásLatinas, the categories are **Especiales** and **Guías**. Music Feeds and WrestleZone already file some guides under Features, so those posts appear in both archives. Running the command again skips completed articles and keeps local edits.

The package includes the article text and featured images. Inline photos still load from their original hosts. Embedded players and social posts may appear as links or quotes. The selection includes older events and schedules, so use the guide to find articles that fall outside the latest posts on the homepage.

To check the articles, photos and both archives on each site, run `python3 tests/shared-content/publications.py ~/Downloads/wordpress-features-guides.zip`.

### Set up privacy pages on the local network

Run `sh bin/shared-content.sh privacy-policies` after installing the publications. Check **Settings → Privacy** on each site. This configures a public WordPress page and a footer link. It keeps published policies and editor changes. The original WordPress starter draft stays in Pages.

The snapshots in `multisite-shared-content/examples/privacy-policies.json` include source URLs. MamásLatinas uses the Evolve Media policy published by CafeMom, which lists both domains. Music Feeds uses its Australian policy. The administrative root has a local demo notice. The three parenting sites explain the name list feature separately from the copied text.

Before production, have the privacy owner review the policy dates, controller and contact details, language, lawful bases, recipients, international transfers, cookies, retention and deletion in logs and backups. Confirm how to handle access requests when someone loses an edit link. Check the mail provider and analytics settings. Never send private links to trackers or enable click tracking. Keep the test inbox private and use test addresses only.

Run `python3 tests/shared-content/privacy-policies.py` with Playwright and Chromium to check the default demo pages, links and mobile layout.

### Install the shared baby name database

Start with the 17-site installation. Download `wordpress-baby-names.zip` and keep it zipped. The earlier features and guides package is optional.

```sh
sh bin/shared-content.sh publications ~/Downloads/wordpress-baby-names.zip
sh bin/shared-content.sh baby-name-details
open http://localhost:8080/cafemom/baby-names
open http://localhost:8080/momtastic/baby-names/
open http://localhost:8080/mamaslatinas/baby-names
```

The import publishes 5,655 shared spellings on those three sites and processes 37 complete guides. CafeMom and Momtastic get 12 guides each. MamásLatinas gets 13, including the bilingual guide from the earlier package. Existing copies keep their post IDs and edits. Featured images are local. Photos within articles still load from their original hosts.

Allow time for WordPress to create nearly 17,000 site posts. The importer reports progress every 250 names. If interrupted, run the same command again. It skips previously imported names and keeps local publication choices and field overrides. The snapshot is for local demos only.

Search for **Sofia** to see both **Sofia** and **Sofía**. Combine **Bilingual** and **Vintage** to see names that appeared in both kinds of lists. Each guide links to the names it covers. Each profile shows five lists at a time from the current publication. The directory defaults to **Random**. Choose **A–Z** or **Z–A** to browse alphabetically. The shuffle stays consistent across pages. Use **Shuffle names** below the results to reshuffle without changing your filters. The first heart prompts for an email address. WordPress saves the name and sends a private edit link when the mail transport accepts the message. Canceling or a rejected send leaves the name unsaved. No inbox confirmation or account is needed. This browser remembers edit access for the publication until you sign out or clear site data. Anyone using that browser can edit the list, so sign out on a shared device. Keep your private email link for other browsers or devices. The initials preview keeps the surname out of the URL and browser storage.

**My list** stays beside the names on a computer and across the top as you scroll on a phone. Saved names show their rank in the search results and on individual profiles. Drag the numbers to change the order. You can also tap a number and then its destination, or use the arrow keys. Later hearts, removals and ranking changes save automatically to the same list. If a save fails, check the message in **My list** and use **Try saving again**. If another tab changed the list, reopen your emailed link to see the latest order.

#### How to email baby name links

On CafeMom, Momtastic and MamásLatinas, choose an email button, enter one address and select **Send email**. WordPress sends the message directly. For a private edit link, enter your own address. For an invitation or a list you want to share, enter the recipient’s address.

For the local demo, run the following command after setup. It starts Mailpit and WordPress. Open [the test inbox](http://localhost:8025) to read the messages. All addresses go to that one local inbox. Use test data because anyone with access to the inbox can use its private edit links. Mailpit keeps up to 200 messages and the inbox is temporary.

```sh
sh bin/shared-content.sh baby-name-mail
```

For delivery to actual email addresses, use Docker Compose 2.30 or newer and your provider’s SMTP credentials. Run these commands in the checkout. The first asks for the server, port, verified sender address, username and password. It uses STARTTLS on port 587 and implicit TLS on 465. The second applies the settings to WordPress. These settings only affect baby name emails.

```sh
python3 bin/configure-name-mail.py
sh bin/shared-content.sh baby-name-mail
```

The setup script writes a private, Git-ignored `.env.names-mail` file. Keep it out of support logs and backups you share. To return to the test inbox, move that file outside the checkout and run `sh bin/shared-content.sh baby-name-mail` again. On a regular WordPress installation with no demo settings, the feature uses the existing `wp_mail()` transport.

A successful send means the mail transport accepted the message. Delivery to an inbox can still fail. A link to localhost only opens on the machine running the demo. For partners on different devices, the site needs an HTTPS address both can reach. Disable email click tracking or link rewriting that removes the part after `#`.

When you send a link, WordPress and the mail provider process the full link and recipient address. Avoid logging request bodies or email contents. The feature stores hourly counts under hashed identifiers, with a limit of six messages per recipient and 20 per IP across the network. The local inbox allows up to 300 messages per IP for browser tests. Run `python3 tests/shared-content/baby-name-sharing-browser.py` with Playwright and Chromium installed against the local inbox. To test rejected sends and invitation rollback, run `sh bin/shared-content.sh wp --url=http://localhost:8080/cafemom --user=1 eval-file /msc-tests/baby-name-email.php`.

#### How to compare privately without accounts

1. Tap a heart and enter your own email address. Keep the private edit link WordPress emails you. To send it again, open **List settings and privacy** and choose **Email me my private link**. Anyone with this link can read and edit your list. There is no password or account recovery. The link has no scheduled expiration.
2. Choose **Invite partner** and enter their email address. Send only the invitation to your partner. It works once within seven days. To revoke it before your partner accepts, open your private edit link and choose **Cancel invitation**. Confirm to disable the link immediately without creating another invitation.
3. Your partner opens the invitation on the same publication. They can select **Connect and save my list** with existing device favorites or tap a heart to start. They enter their own email address and confirm the connection. WordPress sends them a separate private edit link.
4. Matches appear under **Our picks** and next to the names in your list. Both people must independently select **Share my full list with my partner** before either can see the two full rankings. **All names** then opens by default with mutual picks first. Choose **Matches only** to narrow the list. Tap a heart in the comparison to save a partner’s pick. Uncheck sharing to withdraw permission. This stops new full-list requests immediately. Open comparisons check for changes every ten seconds. Disconnecting clears both choices.
5. Use **View matches** or **Email live matches**. Anyone with this separate link can see the current and future matches. Each person uses their own edit link to update their side. Changes save automatically. The matches page checks for updates every 30 seconds. The lowest sum of the two positions wins, with ties sorted alphabetically. Neither individual position appears.
6. Under **List settings and privacy**, **Sign out** removes remembered edit access for this publication across open tabs. It leaves the saved list and your partner connection in place. Use your emailed link to sign back in. Older, independent device favorites remain separate.

Either partner can open **List settings and privacy** and choose **Replace matches link**. Confirm to immediately disable the old link. Both partners can then email the new one. Both lists, rankings and private edit links stay the same. Already-open matches pages clear on their next 30-second check. Previously shared snapshots remain separate.

To change who can edit your list, open **List settings and privacy** and choose **Replace my private link**. Confirm and email the new link to yourself. The previous link stops working immediately. Saved rankings, pending invitations, your partner’s edit link and live matches stay the same. Check that your last change saved before closing the editor. If the connection drops, keep the tab open until the site confirms the change.

Either person can open **List settings and privacy** and choose **Disconnect partner**. After confirmation, both people keep their saved names, rankings and existing edit links. The server immediately stops serving the old matches link. An open matches page clears its results on the next 30-second check. Each person can invite a partner again and the next connection gets a different live link. Previously shared snapshots remain available.

In **List settings and privacy**, use **Download my names and rankings** to save a JSON file containing your own choices. To remove your permanent list, open your private edit link, choose **Delete my list permanently**, and confirm. This removes your saved names and rankings from the site and invalidates your edit link, pending invitation and live matches link. Your partner keeps their own list, ranking and edit link. Device favorites and previously shared snapshots are separate and remain available. The site keeps a revocation marker so the old link cannot be reused.

Private links work on HTTPS or localhost in browsers with Web Crypto. Each permanent list supports up to 100 names. The browser encrypts profile slugs and sends ordered ciphertext and pair-specific matching tokens to the site's lists endpoint. When opening a link, the browser reads the secret from the URL fragment. The list storage endpoint does not receive that secret. The browser keeps the edit credentials in local storage for that publication. WordPress stores the pair in a non-autoloaded site option and checks edit permissions and versions before writing. The profile lookup endpoint receives the slugs needed to display the opened list or matches. Middle and family names are excluded. A partner can learn whether a particular name matches by adding it to their own list. Only invite someone you trust. A localhost link requires access to the same demo address.

#### How to email a copy

- **My ranking** preserves your exact order. Your partner sees both positions side by side for names you both saved.
- **A to Z** sorts all your saved names alphabetically and hides your preferences.
- **Matches only** appears once you connect with a partner or open a ranked list someone sent you. When you’ve both saved the same name, you can email a copy of just your matches in their combined order.

Choose **Email a copy** or **Email matches only**. Expand the name count in the email form to review the exact names and order before sending. Anyone with the snapshot can see its names. The link contains the ordered public profile slugs and does not change after an edit. Previously sent snapshots cannot be revoked. Different spellings such as Sofia and Sofía count separately.

In WordPress, use **Baby Names** for the site's entries and **Shared Content** for shared details and local overrides. New editorial entries start as drafts. The snapshot draws on 695 source lists. Collection labels describe lists, including their subjects and audiences. They do not establish a name's origin, gender or popularity. Some profiles include an attributed sentence from the source. Editors can add verified meanings, pronunciations, origins and nicknames. The extraction omits ambiguous mentions and may retain unusual source spellings.

If the original names are already installed, run only `sh bin/shared-content.sh baby-name-details`. The reference data comes with the checkout. This local command fills empty fields on matching imported spellings and creates a shared revision for each change. It preserves nonempty values, site overrides, publication settings and URLs. A rerun can fill a field that an editor cleared. No ZIP or online lookup is needed for this step.

The research covers 4,861 of the 5,655 spellings. It includes 3,615 origins, 2,662 meanings, 4,050 pronunciation guides and 1,371 lists of nicknames. Missing fields stay blank. Each profile links to the sources for the fields that still match the research. The [source notes](multisite-shared-content/data/baby-name-references/NOTICE.txt) describe the dictionaries, regional readings, article references and limitations. Check disputed derivations and pronunciation with an editor before using the data outside the demo.

Choose **Greek** under **Origin** and enter **wisdom** under **Meaning**. Both Sofia and Sofía match. Switch to **Spanish** to narrow those two spellings to Sofía. The origin filter matches individual entries in a comma-separated list, which may include a root language and the language of a later form. The meaning filter matches part of a phrase and ignores case and accents. MamásLatinas displays Spanish labels and meanings and accepts either **sabiduría** or **wisdom**. Editors can override any of the four fields on their own site.

To verify the installed collection before editing, run the following checks from the repository root.

```sh
python3 tests/shared-content/publications.py ~/Downloads/wordpress-baby-names.zip --name-details
# Requires Python Playwright and Chromium
python3 tests/shared-content/baby-name-email-layout.py
python3 tests/shared-content/baby-name-sharing-browser.py
sh bin/shared-content.sh wp --user=1 eval-file /msc-tests/baby-names.php
sh bin/shared-content.sh wp --url=http://localhost:8080/cafemom --user=1 eval-file /msc-tests/baby-name-details.php
```

## Demo permalinks

The [site URL guide](docs/site-permalinks.md) lists each brand’s editorial paths, catalog paths and redirects. On ComingSoon, use [Movies](http://localhost:8080/site-a/movies) for articles and the [Movie catalog](http://localhost:8080/site-a/catalog/movie) for titles. Each subsite refreshes its routes on the first request after an update.

## Publication History

Open any article and expand **Publication History** in the editor’s right sidebar. The block editor shows it under the **Post** tab. The classic editor uses a side box. Anyone who can edit that article can see the history. Readers never see it on the public page.

The newest event appears first, with the editor’s display name and the date and time in the site’s time zone. Select **Show older changes** for the next ten entries. Draft saves, review submissions, scheduling, publication, updates, visibility changes, trash and restores all appear here. An automatic publication is attributed to WordPress separately from the editor who scheduled it. Autosaves are omitted.

Tracking starts when the update is installed. Retained older WordPress revisions show their author and save time where available. They do not establish who originally published an article. New events survive revision pruning and stay with the article until permanent deletion.

This works on all seven sites for posts and for Reviews, Affiliate Posts, Auto-Listicals and Coverage Timelines where enabled. The plugin sets up the history table automatically.

## Auto-Listicals

Editors can turn catalog recommendations into feature drafts. ComingSoon and SuperHeroHype can rank Movies, TV Shows or both. Reality Tea uses its Reality TV catalog. GameRevolution and PlayStation LifeStyle rank their own eligible games. The main site and DogTime have no matching catalog.

1. Open a published title and write an **Auto-Listical blurb** in **Overview**. Use a shared blurb or enable the field’s local override for site-specific copy. Blank blurbs, unpublished titles and password-protected titles are excluded.
2. Open [Auto-Listicals → Build a feature](http://localhost:8080/site-a/wp-admin/admin.php?page=msc-auto-listicals) on ComingSoon or the same menu on another site. Select a catalog, a score source and up to 50 entries. For a top IMDb movie list, choose **Movies** and **IMDb**, leave the filters blank and click **Preview list**.
3. Review the cards, adjust the headline and choose **Generate feature draft**. Add the introduction and featured image in WordPress. Publish when ready. The feature appears in [All Auto-Listicals](http://localhost:8080/site-a/wp-admin/edit.php?post_type=msc_auto_listical) and published features have their own archive at `/auto-listicals/`.
4. Use **Preview a refresh** to rerun the saved filters or change them. Confirming replaces the entries and preserves the headline and introduction. The change goes live immediately on a published feature. Previews expire after 30 minutes and must be repeated if the proposed entries change.

Choose **Best** for the highest scores or **Worst** for the lowest. Set an optional minimum and maximum. Ranking selects the entries before reading order is applied. A Worst list with **Countdown to #1** saves the lowest score for last.

Rankings use the latest scored, published review on that site or a saved Metacritic score. Movies and TV Shows also support Rotten Tomatoes critics’ scores and IMDb user ratings. Enter scores under **Aggregate review scores** or use the existing import tools. IMDb also reads ratings already stored by OMDb. Generating a list never fetches external scores. Titles without the selected score are skipped. Ties sort by title.

Combine a genre, exact credited name and role, platform or service, minimum score, and original year or decade. For recent arrivals, choose an original or streaming release and a rolling or custom date range. Ranges include both endpoints in the site time zone. A streaming date applies to the title’s assigned services unless release history names a service, such as “Streaming on Hulu”. A TV premiere is the fallback when a streaming service is known and no streaming date is recorded.

Scores, ranks and blurbs stay as approved until a confirmed refresh. Withdrawing a title hides its card while preserving the other ranks.

## Import catalog entries from CSV

Open **Shared Content → CSV Import** on a site that carries the catalog, such as [ComingSoon](http://localhost:8080/site-a/wp-admin/admin.php?page=msc-catalog-csv) for movies or [GameRevolution](http://localhost:8080/site-c/wp-admin/admin.php?page=msc-catalog-csv) for games. You need permission to upload files and to create or edit shared records. Download a template or example from that page. Expand **Column reference** to see the fields, formats and choices for each enabled type.

1. Choose **Create new drafts only**, **Update existing records only** or **Create drafts and update matches**. New entries start as drafts on every eligible site.
2. Upload a UTF-8, comma-separated CSV with a header, up to 500 data rows and 2 MB. Click **Preview import** and expand rows to compare values. Fix any row errors and upload again.
3. Click **Confirm import** within 30 minutes. Keep the tab open while images download. If the records have changed, review a fresh preview. Catalog writes succeed or fail together. Images downloaded before a failure can remain in the Media Library.

**To update an older entry**, open its global editor and click **Download update CSV**. This fills in the type and shared `record_id`. Fill only the fields you want to change. A shared UUID also works in `record_id`. Without it, the importer checks source IDs such as `imdb_id`, then looks for a unique title match. Include the release or premiere year as a full date for movies, shows and games, or the birth date for people. Use the shared record number to resolve uncertain matches.

Supplied values replace the corresponding shared fields, including hand edits and whole lists. Blank cells and omitted columns leave fields unchanged. Changes to published entries go live as sites sync. Each changed record keeps its ID, publication settings, local overrides and previous version in **revision history**. You can restore the earlier version there. An identical upload creates no extra revision.

### CSV example

Use a `type` on every row and a `title` for new entries. You can mix types enabled on the same site. The movie below links to a person in the next row using `@riley`. You can also reference existing records by unique name, shared ID or UUID.

```csv
type,key,title,release_date,genres,actors,imdb_score,listical_blurb
movie,river,The Last Ferry,2026-05-15,Drama|Mystery,@riley,5.2,"<p>A quiet start, followed by a twist.</p>"
person,riley,Riley Green,,,,,
```

Separate list items with `|`. Use YYYY-MM-DD dates, direct HTTPS image URLs or local Media Library attachment IDs, and JSON arrays or objects for JSON fields. Quote cells containing commas, quotes or line breaks and double any quotes inside them. The `listical_blurb` column accepts basic HTML.

### Convert the two editorial lists to CSV

Save both Google Docs as plain text in Downloads. With Python 3 installed, run this from the repository root to create a new CSV with the reviewed poster URLs. This only writes a file and leaves WordPress untouched.

```sh
sh bin/shared-content.sh catalog-from-docs "$HOME/Downloads/2026.txt" "$HOME/Downloads/all-time.txt" --csv "$HOME/Downloads/catalog.csv"
```

Upload the file on ComingSoon. If you previously imported the lists, use **Create drafts and update matches** and check the record numbers in the preview.

## Import the editorial demo directly and publish new entries locally

On an existing seven-site demo network, download both editorial lists from Google Docs using **File → Download → Plain text (.txt)**. Save them as `2026.txt` and `all-time.txt` outside the checkout and web root. With Python 3 and Docker running, run this from the repository root.

```sh
sh bin/shared-content.sh catalog-from-docs "$HOME/Downloads/2026.txt" "$HOME/Downloads/all-time.txt"
```

The command matches the title headings, keeps paragraph breaks and downloads the reviewed poster for each title from IMDb’s image host. Editorial copy stays local. The importer checks the title identities and posters before writing. Append `--check` to run just those checks.

The original lists cover 36 movies and 38 series with 56 rich-text recommendations. Season-specific recommendations belong to their series. The importer publishes new entries on ComingSoon and SuperHeroHype. No features are generated automatically.

**Each import replaces the supplied shared details, blurbs and posters in place, including hand edits.** It leaves existing blurbs alone for the 18 titles without supplied copy. Site overrides, independent featured images, publication choices, unrelated fields and record IDs are preserved. Earlier values remain in the shared revision history.

An exact source ID takes priority over title and year. An untouched training record automatically retired for rebuilding can be reused with its original ID. The command reports ambiguous matches, manually archived records and trash as skipped, with their shared record numbers. Resolve those identities or restore a record you want to keep and rerun the same command.

If a skipped entry has no year, verify the film or series before linking it. Append `--match=IMDB:RECORD` to update just that title using the IMDb ID and shared record number shown in the warning. For example, if you have confirmed that shared record 123 is Curry Barker’s *Obsession*, preview the match with the following command.

```sh
sh bin/shared-content.sh catalog-from-docs "$HOME/Downloads/2026.txt" "$HOME/Downloads/all-time.txt" --match=tt37287335:123 --check
```

Remove `--check` to apply it. The command downloads only the selected poster, keeps the existing post IDs and fails if the record is missing, inactive, incompatible or another record owns a matching source ID.

If you already have the prepared private ZIP, use `sh bin/shared-content.sh catalog-import "$HOME/Downloads/catalog-74.zip"` to skip poster downloads. Both commands accept `--offline` to skip WordPress DNS checks and retain official website addresses in source metadata. Run again with working DNS to populate missing validated links. Verify artwork rights before using these local examples on a public site.

## Compare two reviews of The Dark Knight

With the local demo running and the same 2008 movie published on both sites, run the following command from the repository root.

```sh
sh bin/shared-content.sh dark-knight-reviews
```

Open the review scores on [ComingSoon](http://localhost:8080/site-a/catalog/movie/the-dark-knight#review-scores) and [SuperHeroHype](http://localhost:8080/site-b/catalog/movie/the-dark-knight#review-scores). ComingSoon gives the film 9/10 and SuperHeroHype gives it 10/10. Choose **Read our review** on each site to compare the two pieces. Each publication can edit its own copy and score under **Reviews**. Both pages still use the shared movie record for the critic scores.

The command prints both review links and preserves edits on repeat runs. If it finds a conflicting review or an unpublished sample, it stops before making changes.

## TV Show editing

ComingSoon, SuperHeroHype and Reality Tea share the TV Show editor. Use the same controls as Movies for the synopsis, questions and answers, linked cast and characters, crew, review scores, trailers, watch options, production budget and regional release history. Editors can override shared values on individual sites. The upgrade keeps the existing site assignments, custom field definitions and episode links.

Reality Tea receives a show only when its genres include **Reality TV**. The show may have other genres too. Episodes follow their parent show. Changing the genre or moving an episode updates the site through the shared queue. Previously delivered posts that no longer qualify are hidden from the site and editor lists. Their IDs, overrides and publication settings are preserved if they qualify again. ComingSoon and SuperHeroHype keep their existing coverage.

TV Show detail pages use the same 2:3 poster frame as Movies. They look for portrait artwork in **Poster**, **Promotional Images** and **Featured Image**, in that order. When only widescreen artwork is available, the poster slot shows the Movie placeholder and the gallery retains the artwork.

Use **Episode runtime** for the length of a typical episode. TV Shows use television ratings, series status, premiere and finale dates, network, creators, airtime and season and episode counts. Theatrical release dates and box office receipts remain Movie fields. An explicit streaming release takes precedence over the series premiere in **Coming to Streaming**.

### Publish the two TV catalog examples

From an existing local seven-site checkout, run the following command. Pulling code alone leaves your WordPress database unchanged.

```sh
sh bin/shared-content.sh tv-demo
```

Open [ComingSoon TV Shows](http://localhost:8080/site-a/catalog/show) or [SuperHeroHype TV Shows](http://localhost:8080/site-b/catalog/show). The command prints both catalog URLs if your port differs. It publishes **WandaVision** (9 episodes) and **Daredevil: Born Again** (17 released episodes) on those two sites. Reality Tea keeps its Reality TV filter.

The importer fills missing fields, links credits, and reuses existing series and episodes. Matching drafts are published. Conflicting identities, protected posts or explicit removals stop the import for review. Rerunning the command preserves populated fields and local overrides. The bundled examples include source links and TVmaze attribution under [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/). No artwork is downloaded.

## Comic Books on SuperHeroHype

Version 2.8.0 adds [story timelines](docs/timelines.md), including an editable MCU example with movie and TV columns, phase colors and relative dates.

Version 2.7.0 replaces thin training stubs with a complete-data rebuild requiring descriptions, linked cast/crew and downloaded poster/featured artwork, and adds shared Franchise pages containing multiple movies and TV shows. See [the training and publishing workflow](docs/training-and-bulk-publishing.md) and [Franchise pages](docs/franchises.md).

Version 2.5.0 added live upcoming-release guides, streaming-service logos/profiles and an admin generator for monthly pages. See [the release-page workflow](docs/upcoming-releases.md).

Version 2.4.1 added GCD cover imports and direct Comic Book arc assignments, with fixes from the comic audit. Version 2.4.0 introduced Comic Books, Comic Issues and Story Arcs on Site B. Series pages list their issues; arcs provide a reading order across series. Search and batch-import metadata from the free Grand Comics Database API, then set arc membership and part numbers in the editor. Exact on-sale dates feed the release calendar. See [the comic workflow](docs/comic-books.md) and [audit findings](docs/comic-audit.md).

## Seven-site network with six branded catalogs

The **Multisite Shared Content** plugin provides distinct TV Show, Episode and Movie schemas, with authoritative network records, native posts on each participating site, per-field overrides, relationships, noindex, and supported ACF controls. Follow [the Mac shared-content quickstart](docs/shared-content-quickstart.md). Catalog detail pages show one overview, and TV season links load episodes without a full page refresh.

Movie editors can set original synopses, viewing links, FAQs, additional crew, score context and release history in Shared Content or ACF. Use **Production budget source URL** to cite the budget figure. Tag news posts with the movie title or slug and with a coverage type such as **Interviews**, **Features**, **Reviews** or **News**. On the local shared-content network, `sh bin/shared-content.sh movie-preview` applies the Iron Man example as Site A overrides and adds sample coverage. The optional positional arguments are Site A attachment IDs for the backdrop, poster and gallery image.

When the same movie record is published on ComingSoon and SuperHeroHype, its **Coverage** feed includes published articles from both sites. Choose the movie in **Media Mentioned** or use its title tag. Articles from the other site display its logo and open on that site's own URL. Run `sh bin/shared-content.sh iron-man-coverage` on the local network to publish two sample stories per site for the shared Iron Man record.

For commercial score display, Rotten Tomatoes® provides licensing and attribution guidance, and Metacritic’s terms call for written permission to use its content commercially. [Rotten Tomatoes licensing](https://www.rottentomatoes.com/help_desk/licensing) · [Metacritic terms](https://www.fandom.com/terms-of-service-pp1)

`sh bin/shared-content.sh movie-portraits` adds the bundled Wikimedia Commons portraits to linked Iron Man People profiles on Site A and publishes their drafts. Existing portraits take precedence. Each bundled portrait has source, author and license details in the movie and profile footers.

### Layouts

Each dashboard has its own **Layouts** menu. Changes stay on the current site.

- **Homepage Layout** keeps the existing homepage builder on ComingSoon, SuperHeroHype, GameRevolution, PlayStation LifeStyle and Reality Tea. The main site and DogTime keep their own homepages.
- **Article Sidebar** is available to editors on all seven sites. Choose modules from the library and drag the handles or use the arrows to set the order. Open **Edit** to set a heading, choose one to six items, or switch between thumbnail cards and headlines. Category feeds can be added multiple times. Related Stories uses the current article’s categories. Other feeds depend on the site’s existing editorial and catalog features.
- **Hub Pages** lets editors on all seven sites design a custom first page for any existing tag. Search by name or slug and click **Create Hub Page**. Use the WordPress block editor to add columns, images and text. Move the **Tagged Articles** block anywhere and choose cards, a list or headlines only. It updates as articles are published. **Publish** applies the design at the existing tag URL. Subsequent archive pages and RSS feeds keep their usual behavior.
- **Top Menu** controls the primary navigation on each site. Choose **Match main menu** to use the main links on the homepage too, or **Separate menu** to edit the homepage independently. Switching to a shared menu keeps your separate homepage links for later. The database buttons and catalog strip stay independent.
- **Ads** manages each site’s ad code and sizes. The dashboard checks both `manage_options` and `unfiltered_html`. On multisite this requires a network super admin.

The default article sidebar places Movie News on ComingSoon and Latest News elsewhere between right rails A and B. Each ad can appear once. Empty feeds, disabled placements, password-protected stories and the current article are skipped. Use **Save sidebar** to apply edits or an empty sidebar. **Restore defaults** loads the starting order for review before saving. The sidebar appears below the article on narrow screens. Article settings do not rearrange archives, catalogs or homepages.

#### Removing a custom tag layout

Go to **Layouts → Hub Pages → Custom layouts** and click **Restore tag layout**. The standard archive returns immediately. The tag, its description and its articles stay intact. The design remains a draft that you can reopen with **Edit layout** and publish again. You can also reach a tag’s layout from **Posts → Tags → Hub Page**.

#### Editorial category pages

ComingSoon, SuperHeroHype, GameRevolution, PlayStation LifeStyle and Reality Tea use the same responsive layout for editorial sections. The newest story leads the first page. Busier sections show three more headlines beside it. Editors can change the artwork with the post’s featured image. ComingSoon’s [Movies](http://localhost:8080/site-a/movies) and [TV](http://localhost:8080/site-a/tv) pages keep their separate news and feature archives. The default ComingSoon menu omits Genres. Saved custom menus remain editable under **Layouts → Top Menu**.

To populate the local seven-site demo, start Docker and run the following command from the checkout.

```sh
sh bin/shared-content.sh category-demo
```

This adds 106 fictional sample articles with bundled artwork across the five publications. They are published locally and editable under **Posts**. They appear in category pages, article type archives and their sidebars. The homepage and RSS queries skip them. Running the command again leaves installed stories and editorial changes alone.

#### Publishing guides

On ComingSoon, choose a category such as **Movies** and select **Guides** under **Article Types**. The article will show **Movie Guide** above its headline. On the other sites, select **Guides** and a topic under **Categories**. See the [article types and archive links](docs/site-permalinks.md#article-categories-and-types).

You can add just the 32 sample guides to your local installation with the following command.

```sh
sh bin/shared-content.sh guides-demo
```

This publishes 12 guides on ComingSoon and four on each of the other five publications. The main site gets the Guides category without sample posts. The examples use bundled artwork and stay out of the homepages and RSS feeds. Running the command again preserves edits and skips previously installed guides.

#### Editing the top menu

Open **Layouts → Top Menu** and choose the menu you want to edit. Select a link type and a destination, customize the label and choose **Add item**. **Section with submenu** creates a heading. Choose it as the parent of other items to build a dropdown. Any link can also have children. Drag to reorder within a level, use the arrows to change levels, or select a different parent under **Edit**. Removing a parent moves its children up one level.

Choose a category or tag, a published post, page or individual catalog entry, a post type archive, the homepage, an available homepage section or a custom URL. WordPress destinations follow permalink changes. A withdrawn link disappears from the public navigation. If it has visible children, the label remains as a section.

**Save menu** applies changes to both tabs on this site. **Restore defaults** resets only the selected tab when saved. The original theme navigation stays in place until you customize it. Each menu supports up to 60 items and four levels.

#### Ad placements

Each fixed-size slot starts with a local SVG showing its dimensions. Choose **Ad code** and paste a trusted HTML or JavaScript tag to enable it, or choose **Off** to remove the space. Existing ComingSoon settings carry over automatically.

| Placement | Desktop default | Narrow screens |
| --- | --- | --- |
| Below navigation | 970 × 250 | 320 × 150 below 970 px |
| Right rail A beside Latest, above article and archive headlines, beside catalog results and above title facts | 300 × 250 | 300 × 250 below the feed or article |
| Right rail B after headlines or title facts | 300 × 600 | 300 × 250 below the headlines |
| Homepage above the footer | 970 × 250 | Hidden below 970 px |

These positions follow the [ComingSoon homepage](https://www.comingsoon.net/), [TV archive](https://www.comingsoon.net/tv) and [article layout](https://www.comingsoon.net/movies/news/2248459-avengers-doomsday-kang-jonathan-majors-what-happened). Both rails support either desktop size. Catalogs and Movie and TV Show details keep their top banner and hide rails below 1100 px. With no facts panel, titles show at most one rail ad. Catalog filtering preserves the existing ad.

Use responsive tags for slots that change size. **Shared provider code** goes in the page head once when a placement on that page uses ad code. Desktop-only tags must support dynamic insertion. The optional desktop **Page skin** has no fixed dimensions and starts off. A scheduled takeover overrides the skin and its banner replaces the top ad when present.

### Advertising takeovers

In the site's dashboard, open **Ad Takeovers → Add Ad Takeover**. Choose **Entire site**, **Selected pages**, or **Tagged pages**. For selected pages, type a few letters of a published title and choose it from the dropdown. For tagged pages, choose one or more WordPress tags. A published article or page qualifies when it has any of those tags. Individual page selections take precedence over tags, followed by entire-site campaigns.

Choose Media Library artwork, destinations and a palette. The optional wallpaper covers the page background and the campaign logo appears in each ad. Publish to display it, or choose **Off** to suspend it. On wide screens the side ads follow the reader’s scroll and stop above the footer. The top banner also appears on narrow screens.

In **Publishing period**, enter a start, an end, or both using the site timezone. Publish the campaign to arm the schedule, and use **Preview saved takeover** to check it as an administrator. Existing campaigns with blank dates keep their usual behavior. If a CDN or server serves cached pages before WordPress runs, exclude takeover URLs from that cache when scheduling ads.

Run `sh bin/shared-content.sh takeover-demo` with Docker Desktop running to install or refresh the page-only Avengers: Doomsday example on Site A. It finds the published movie or creates a local preview and prints its URL. The ads combine Marvel Studios’ official logo with original concept artwork. The command adds verified character credits, fills missing images, and publishes linked People drafts on Site A. Six bundled credit cards use initials where a reusable photo could not be verified. Existing trailer selections and profile images are preserved.

Run `sh bin/shared-content.sh star-wars-demo` to refresh Site A’s A New Hope movie and install its separate 50th-anniversary takeover. The sample runs February 12 through February 21, 2027, in the site timezone. The command prints the campaign editor link and the movie URL. The movie lists the February 19 theatrical re-release in its release history. [StarWars.com announcement](https://www.starwars.com/news/star-wars-50th-anniversary-theatrical-release)

The manual WordPress installer `site-takeovers-1.3.1.zip` is built by `python3 tools/package-msc.py`.

YouTube trailers use their individual video thumbnails automatically. Vimeo trailers show their own player preview. Movie pages display genre labels in title case and omit a trailing “film” while keeping the saved category names. On an existing local demo, run `sh bin/shared-content.sh restore-demo-genres` to restore the genre assignments supplied by earlier takeover installers.

In **Shared Content → Manage fields** and the ACF editor, use the visual editors for descriptions and synopses. Search categories by name and use the remove button on a selection to clear it. In **Cast and crew**, find a Person once and assign all of their roles on the same row, including an actor’s character. Movie ratings and release statuses use controlled menus. Network administrators can add choices under **Shared Content Network → Categories**.

In **Manage fields**, add release dates, viewing links, questions and answers, and external IDs with labeled controls. Both editors put Cast and crew after the other fields. Aggregate review scores, optional editorial details and additional settings open on demand.

Catalog archives now use designs suited to Movies, TV Shows, Games, People, Episodes and company/platform directories, with metadata instead of excerpts, scoped search/filtering and asynchronous pagination. See [the archive guide](docs/catalog-archives.md).

Version 2.3 adds site-specific editorial Reviews with 1–10 half-point scores, verdicts and positives/negatives. Item images and score sections prioritize the site’s own published review, with Gold/Silver/Copper recommendations. Image badges show only published editorial reviews; aggregates appear on item pages. Games import Metacritic/OpenCritic from Wikipedia without API keys; Movies/TV keep OMDb. See [the review editing and score-source guide](docs/reviews.md).

Version 2.2 adds trailer fields for Movies, TV Shows and Video Games, embedded YouTube search using the existing Serper key, and a compact trailer carousel showing three videos across on desktop, two on tablets and one on phones. Sidebars show five actors in saved credit order with a link to the full cast.

Version 2.1 adds shared company, developer, publisher, console/platform, streaming-service and TV-network pages, with published relationships in detail sidebars. Empty Episode sections are hidden. Release calendars offer month/week views and expandable daily limits. See [the update and editing guide](docs/update-2.1.md).

Poster and other image fields include **Google Images / image URL**: search Google Images inside the editor, select a result, preview it and save. Configure a private Serper key under **Network Admin → Shared Content → Image Search**. See [the image workflow](multisite-shared-content/docs/presentation.md#google-images-and-image-urls).

ACF includes **Save and publish on this site** and a network-administrator **Save and publish globally** action. See [the ACF publishing guide](multisite-shared-content/docs/acf.md#publish-from-acf).

For existing installations, [the 1.8 update guide](docs/update-1.8.md) covers the one-time Site A catch-up, duplicate Person checks, Select all import data, global defaults and delivery status, public season pages and footer credits.

```sh
sh bin/shared-content.sh setup
sh bin/shared-content.sh demo
```

This creates the main site plus ComingSoon, SuperHeroHype, GameRevolution, PlayStation LifeStyle, DogTime, and Reality Tea with fictional news, Video Games via IGDB, per-site content-type controls, Sony filtering and dynamic release calendars. Follow [the 2.0 update guide](docs/update-2.0.md) for Mac update commands and private IGDB configuration. It runs a local synchronization worker. See [the ACF guide](multisite-shared-content/docs/acf.md) and [verification/limits](VERIFICATION.md). Build the installable ZIP with `python3 tools/package-msc.py`. See [the TV/Movie field lists and upgrade instructions](multisite-shared-content/docs/content-fields.md).

### Import the existing GameRevolution catalog

The importer reads GameRevolution’s public WordPress API. It maps the overview, release dates, platforms, genres, developers, publishers, player count, ESRB rating, and cover to shared Video Game fields. It uses GameRevolution and IGDB IDs to reuse shared records and fills missing fields on a repeat run. New records follow the Video Games publication default, which is Draft in the standard installation.

The repository includes an offline Resident Evil 2 example. Run this from the local checkout with WordPress running. Find the imported fields in **Video Games** on GameRevolution.

```sh
sh bin/shared-content.sh gamerevolution-demo
```

The demo imports metadata. Covers and screenshots are available through the media import when the source allows downloads.

```sh
# Import the live example, including its cover and screenshots.
sh bin/shared-content.sh wp --url=http://localhost:8080/site-c/ --user=1 msc gamerevolution \
  --game=739224 --with-screenshots

# Preview the first page of the catalog.
sh bin/shared-content.sh wp --url=http://localhost:8080/site-c/ --user=1 msc gamerevolution --dry-run

# Import every page with cover images.
sh bin/shared-content.sh wp --url=http://localhost:8080/site-c/ --user=1 msc gamerevolution --all
```

Use `--page=N --all` to resume at a reported page. Use `--metadata-only` to skip media downloads or `--with-screenshots` for the full image gallery. Review titles with ambiguous matches and run a single-game import with `--target=<shared-record-uuid>` to connect an existing game. The API lists release dates and platforms separately, so imported date rows show a platform and region as unspecified. The migration imports game entries. Reviews and article pages use their own workflows.

#### Import when the API returns HTTP 403

A slug lookup can also use the individual REST URL advertised on the game page. For requests denied by the source, import GameRevolution’s exported JSON through standard input. A raw REST game response, collection response, or catalog export is accepted. `--metadata-only` runs fully offline.

```sh
sh bin/shared-content.sh wp --url=http://localhost:8080/site-c/ --user=1 msc gamerevolution \
  --input=- --metadata-only < gamerevolution-games.json
```

With shell access to GameRevolution’s WordPress installation, run `wp eval-file /path/to/tools/gamerevolution-export.php 1 > gamerevolution-games.json` there. The number selects a catalog page. The export includes screenshot URLs and the total page count. Run the local import for each exported page. Use `--with-screenshots` in place of `--metadata-only` to download the artwork from the URLs in the export.

## Affiliate Posts

To publish a local ComingSoon test article with all nine layouts, run `sh bin/shared-content.sh affiliate-demo`. Open the URL printed by the command or visit [the layout preview](http://localhost:8080/site-a/?name=affiliate-layout-preview). It creates three controller items with Amazon links and copies photos from Wikimedia Commons into the Media Library. Bundled illustrations cover offline imports.

The demo reads the local marketplace and Associates tag from **Settings → Amazon Items**. The products were matched to US listings. Without a configured tag it labels the preview as test tracking and uses `msc-preview-test-20` on the three demo items only. Rerun the command after configuring the tag. It reuses the post, products and artwork and leaves the site's settings alone.

Open a product under **Affiliate Posts → Affiliate Items** to see its destinations in **Retailer links**. The Amazon row shows the full link from the imported product, including the active tracking tag. Use **Change Amazon link** to return to the importer. Untagged listings appear in the editor only.

To offer more stores, choose **Add retailer**, enter the name and tracked HTTPS URL, then use **Choose logo** to select an image from the Media Library. Use **Open link** to check the destination. Repeat for more stores and click **Update**. The Amazon badge appears first on public cards. Other stores display their logo or their name when no image is selected. Product changes apply to blocks, lists and shortcodes.

Affiliate Posts and regular articles with retailer links show one combined disclosure after the closing text. It covers every linked retailer in the article’s lists, blocks and shortcodes.

In **Posts → Add Post**, insert **Affiliate items** wherever you want a recommendation. Editors and administrators can browse the site's published products, page through the choices, or search by name. Click one, two or three products to show them side by side. Click a selected product to deselect it. Use **Move left** or **Move right** to change the order, optionally add pick labels, then click **Done**. Select the block and click **Choose items** to edit it again.

Each block has its own layout. **Compact** shows the product name, image, review link and shopping button when available. **Normal** adds the description. **Expanded** adds specifications, feature highlights, pros and cons. On small screens readers can scroll across the row. Add more blocks for independent groups. Updates to the original item carry through to each placement. Draft and password-protected items stay hidden.

Include the brand in the product name when you want readers to see it. The separate **Brand** field stays available for product schema and search. Type a brand in **Affiliate Posts → Affiliate Items** or either item picker to find matching products. Search uses editorial values and currently cached Amazon brands without making live catalog requests.

Open **Affiliate Posts → Add Affiliate Post** and write your introduction. In the article body, use the **Affiliate items** block to search for published products, preview their cards, and arrange or label them. The selected products are stored per post. The archive and posts use `/post/`. Existing `/affiliate-posts/` and `/item-lists/` links redirect to their new addresses. Existing lists keep their order and can use the block when edited.

Create reusable products under **Affiliate Posts → Affiliate Items**. Paste an Amazon product URL or SiteStripe short link in **Import an Amazon product**. The editor fills the Amazon link, ASIN, marketplace, image and any available product name, brand, description, and features. Search by name or ASIN in the same field when a lookup provider is configured. Review the populated fields and **Card type**, make any editorial changes, and publish. The card chooses category-specific specs for headphones, displays, games, gaming gear, movies and TV, books, collectibles, computing, home products, and pet supplies. The automatic choice can be overridden. Under **Card editorial**, enter a blurb and one pro or con per line. The same notes appear in the Item List preview, published list, and shortcode. Specifications use documented catalog attributes and explicit details in the listing copy. Cards leave missing specifications out. You can paste the item’s **Article shortcode**, such as `[affiliate_item id="123"]`, into another post on the same site.

For a hardware review, publish the product under **Affiliate Items**, then choose it in **Reviews → Add Review → Reviewed item**. Consoles in the catalog can also be the review subject. Product cards automatically link to their latest published review and show its score. Choose an existing review in **Related review** to override the automatic link. Product, ItemList, and qualifying Review data appear in Yoast’s generated graph on pages showing the cards or the hardware review.

Configure Creators API and the site’s Associates tag under **Settings → Amazon Items**. The network Serper key under **Shared Content → Image Search** is the fallback. It supplies indexed listing details and photos only when it finds a match for the exact Amazon ASIN. Saving an Affiliate Item copies a matching image from the Google lookup to the site’s Media Library and sets it as the featured image. Existing editorial featured images are kept. Photos supplied through Creators API are displayed from their source URL. Leave WP-Cron enabled to refresh the imported details. You can override an image with the item’s featured image.

## Evolve Crossposts

Run `sh bin/shared-content.sh crossposts` on the local multisite or network-activate the standalone plugin packaged by `python3 tools/package-msc.py`.

In **Posts → Add Post**, save the original, then open **Crossposts**, mark the post for crossposting, select destination sites, and click **Send drafts**. Editors can send to sites where they can edit other authors’ posts. Each destination gets an editable draft under **Posts → Crossposts**, using the normal post URL structure when published. The copy keeps the author, article, featured image, image caption and alt text, and embeds. The article body keeps link text and removes ordinary hyperlinks.

Review and publish each copy on its destination site. The canonical and Yoast social URL point to the original once it is public. An existing draft or published copy is reused when you send again, preserving its destination edits.

## Evolve Syndication

Evolve Syndication is a separate plugin. On an existing local multisite, run
`sh bin/shared-content.sh syndication` to mount and network-activate it.
For a WordPress deployment without Docker, run `python3 tools/package-msc.py` and install the standalone plugin archive from `dist/`.

A site administrator configures Yahoo, AOL, NewsBreak, and SmartNews in **Settings → Syndication** on each site. Select a partner to open its settings. Every destination starts disabled. Choose the post types that can be sent and whether eligible articles of those types are included by default. The enable switch controls whether the feed is served. The inclusion default controls articles that use the site's setting.

Under **Publishing rules**, search for and select **Excluded categories** and **Excluded tags** for each destination. A post assigned any selected term is held from that feed even if an editor opts it in. Subcategories can be selected individually. The article’s Syndication panel shows the reason.

Editors can use **Syndication** in a post's settings to see each destination's status, inherit the site default, include the article, or exclude it for each partner. Inclusion requires a published, unprotected article of an allowed type and any required partner fields. Partner feeds omit Affiliate Items blocks and legacy item shortcodes before checking the remaining story against partner rules, including minimum length. WordPress feeds also omit the product cards. Mark articles with separate affiliate links so they are held back on destinations without commerce approval. Prototype sample articles are excluded.

Before enabling a production feed, enter the approved brand details, format, feed name, and access settings. Use the displayed HTTPS feed URL for onboarding or have the hosting team route the existing feed URL to it. Keep existing external article IDs when changing providers. The **Legacy ID** field on an article allows a partner-specific ID to be retained. Existing feed and canonical-policy fields record the partner setup for reference.

Yahoo JSON feeds include a `Link` header with `rel="next"` when another page is available. Follow that URL within 30 minutes to keep UTC ordering and skip previously delivered articles, including when multiple posts share a GUID.

Excluding or unpublishing an article removes it from the export. Use the publisher portal for withdrawal of a copy that is already live. The plugin serves feeds for partners to fetch and does not receive publication or acceptance receipts.

## Structured data in the editor

With Yoast SEO active, Editors and Administrators can open **Structured Data** in the block editor’s Post settings, below the Classic Editor, or in the shared record editors. Open **View or edit structured data** to see the values for the saved post. Open a record to see its fields, choose **Edit fields** to make changes, and select **Save changes**. If a post has custom values, **View Yoast defaults** shows the automatic values and **Restore Yoast defaults** switches back to them.

Schema changes save separately and apply only to the current site’s copy of the post, including when other shared fields are being edited globally. An override replaces the full graph and should be reviewed when the post changes. Normal news editing remains available to Authors. Custom editorial tools require Editor-level access plus any existing site or network permissions.

## Editorial coverage timelines

On ComingSoon, SuperHeroHype, and Reality Tea, open **Coverage Timelines** in WordPress. Select and order published stories and optionally link a person, movie, or TV show. Publish the timeline to give the story its own page. In an article, insert the **Coverage Timeline** block and choose the published timeline. The widget shows up to six recent updates along a horizontally scrollable timeline and links to the full story list.

Use **Layouts → Homepage Layout** to build rows with one to four columns. Pick a row layout, then click an empty column to add a section. Use **Desktop widths** for splits such as 75/25 or 50/25/25, or enter custom percentages that add up to 100%. Drag a section between columns or use its **Move** button to place or swap it. Empty columns stay on the board for editing. The public homepage only displays columns with content, wrapping on smaller screens and stacking on phones. Add a published Coverage Timeline to its own column or row. Its card headline and destination are editable on the timeline. On Reality Tea, place **Get the Tea** independently in **Homepage Layout**. **Restore original layout** restores the standard section order and clears temporary timeline placements. Layout settings apply to the current site. The existing DogTime layout uses its own template.

The **Optional sections** picker includes Latest Reviews, Trailers & First Looks, Interviews, Latest Features, Guides & How-Tos, Recently Updated in the Database, Coming to Streaming, Franchises to Explore, Comic Issue Spotlight, and Reality TV Recaps. The picker offers modules that fit the site. Story feeds use published articles and their categories or tags. Catalog and release modules read the current site’s public catalog. Empty modules won’t take up space on the homepage.

On ComingSoon, SuperHeroHype, GameRevolution, and PlayStation LifeStyle, choose **New Topic Spotlight** from an empty slot in **Layouts → Homepage Layout**. For each spotlight, choose an automatic feed of the four newest public posts matching a tag or catalog title, or select and order up to four published stories yourself. Automatic title feeds match by tag and by Media Mentioned links when supported. Use **Configure** on a spotlight to edit it, then **Save homepage layout** to publish the layout and its spotlight settings together. Removing a spotlight from the board keeps it available to add again.

Set the headline, introduction, and colors in the spotlight editor. Choose a background from the Media Library or import it through **Google Images / image URL** using the network’s Serper configuration. Use **Crop frame** to select a shape and adjust the image position and zoom. Switch **Homepage preview** between desktop and mobile to see the crop with its copy and articles at the width the section takes up on the homepage. The image fills each spotlight under a continuous gradient. The crop preserves the original attachment.

Run `sh bin/shared-content.sh movie-spotlight-posts` to add six published sample articles for Iron Man and six for Avengers: Doomsday on ComingSoon. Each post selects the corresponding movie in **Media Mentioned** and has its own 1200 × 675 featured illustration. Both movie pages must already be published on the local site. Rerun the same command to update the original sample artwork on an existing installation.

To feature a developing story on Reality Tea, open **Get the Tea → Create a coverage hub**. Set a short card headline about the development and choose a 1200 × 675 or equivalent 16:9 image of the subject. The hub displays the category and current status. Choose a tag so newly published posts using it appear on the hub, select the important timeline updates, and publish. Back in **Get the Tea**, set **Homepage section heading** and arrange up to six published hubs. Each homepage card uses the same layout.

Run `sh bin/shared-content.sh coverage-demo` to fill six **Get the Tea** slots with 48 sourced articles on developing celebrity, royal, court, and reality TV stories. Each sample hub shows the available coverage at a dated point in the story. The newest tagged story or curated timeline entry appears first on the hub. Reporting links and illustration credits appear in the footer. The command refreshes the stock demo board and preserves custom hub selections and headings.

## Network homepages and Reality Tea

ComingSoon, SuperHeroHype, GameRevolution, PlayStation LifeStyle, and Reality Tea use the layout from ComingSoon Homepage Preview D at their site root. The existing preview is still available at `/site-a/homepage-preview-d/` if installed. DogTime uses its own homepage.

Each site has its own **Featured Posts** page in WordPress. Editors can fill up to six positions. The homepage sizes the grid to the selected stories and hides it when no positions are filled. Trending uses that site's Jetpack data when available. In the local prototype, seeded rankings are labeled as samples.

Use 1200 × 675 or another 16:9 size for article artwork. The shared homepage and Recent Articles cards crop existing thumbnails to that ratio.

The two gaming homepages use the games calendar and show platform names on the cards. PlayStation LifeStyle follows the Sony console and handheld policy. When a site has no releases in the current week, its homepage can show dated releases from nearby weeks under a separate notice.

**Across the Network** runs under the weekly release section on ComingSoon, SuperHeroHype, GameRevolution, and PlayStation LifeStyle. Each homepage shows up to four public posts from the other three sites, ranked by total Jetpack Stats views over seven days. Each source site refreshes its own ranking through hourly WordPress cron. Featured Posts and recent stories fill open slots when Stats data is unavailable. The cards use each source site's logo and link to the original article.

Run `sh bin/shared-content.sh comingsoon-weekly-demo` to populate the local ComingSoon weekly lineup with original series posters and episodes. The demo covers the current week and the following three weeks. Run the command again to move the sample schedule forward while preserving dates edited in WordPress.

Run this command to add Reality Tea to an existing local network or refresh its examples.

```sh
sh bin/shared-content.sh network-homepages
```

The installer creates `/site-f/` with fictional reality TV shows, episodes, profiles, and related coverage. Each of the six fictional series has an original 1200 × 675 poster. Rerunning the installer refreshes the original sample posters and keeps any artwork selected by editors. It moves the stock Hello World post to the Trash and initializes Featured Posts when no editorial selection exists.

On Reality Tea, **What’s On This Week** follows Trending. Its 2:3 cards prefer a portrait image in the show’s **Poster** field, then a portrait from **Promotional Images**. The fictional shows have both portrait and widescreen artwork. **Get the Tea** appears below Featured by default. The TV Shows directory and its facets include series with a reality TV genre. Editors can set **Airtime** and **Airtime time zone** on TV shows and episodes, or the equivalent streaming fields on movies. The weekly homepage cards display the time and the network or service when available.

Run the following command to install the fictional weekly listings and publish the December 3, 2026 snapshot on all sites where each type is enabled. The 20 series use IMDb’s Reality-TV popularity sort. The 20 profiles follow the order of the IMDb member list *reality personalities*. The importer checks existing IMDb identifiers and preserves existing editorial fields. [IMDb series results](https://www.imdb.com/search/title/?title_type=tv_series&genres=reality-tv&sort=moviemeter,asc) · [IMDb member list](https://www.imdb.com/list/ls4117482993/)

```sh
sh bin/shared-content.sh realitytea-catalog
```

Add the artwork to the published snapshot with `sh bin/shared-content.sh realitytea-artwork --download`. This fetches the 40 JPEGs on the Mac and passes them to WordPress for an offline import. A path to the artwork ZIP can also supply the JPEGs. The importer restores missing files and preserves readable local artwork.

## DogTime on Site E

From the existing multisite checkout, install Site E with:

```sh
export PATH="/Applications/Docker.app/Contents/Resources/bin:$PATH"
sh bin/shared-content.sh dogtime-demo
```

Open [Site E](http://localhost:8080/site-e/) using the port in your local WordPress URL. Setup creates DogTime. The optional demo seeds 20 Dog Breed profiles, 36 fictional Dog News posts and 24 Health Guides. Repeat the command to add missing samples and upgrade previous seed profiles to the current DogTime layout and breed information. The upgrade preserves editorial edits and local overrides. The catalog uses bundled breed photos and requires no external API calls.

Edit profiles from **Dog Breeds** in the Site E dashboard. Breed fields use the same Shared Content and ACF workflow as the other catalogs. Manage site participation in **Network Admin → Shared Content → Sites and Content Types**. News and health guides are ordinary WordPress posts with breed tags.

### Import the full DogTime directory

Run the import from the local checkout with Docker running and Python 3 available. If DogTime returns **403 Forbidden** or you want to prepare the demo without contacting DogTime, save the supplied breed directory in Downloads and run this command.

```sh
sh bin/shared-content.sh dogtime-breeds --snapshot "$HOME/Downloads/dogtime-breeds-2026-12-21.json.gz"
```

The importer verifies the file before it touches WordPress. It accepts the original download or the `.json` file Safari may unpack automatically. The saved directory has 556 profiles, including Poodle. It includes ratings for 510 breeds and links to the original photos. The profiles and breed finder work without DogTime access. The photos still need to load from DogTime.

The importer keeps a verified copy in `dist/dogtime` for future runs if the live directory is unavailable. To copy photos into the Media Library when DogTime is reachable, repeat the snapshot command with `--photos`. That step skips profiles edited since recovery.

To fetch the live directory and images, use the following command. It requires access to DogTime and, on first use, PyPI. Allow time and disk space for several thousand photos.

```sh
sh bin/shared-content.sh dogtime-breeds
```

The command reads the [DogTime breed sitemap](https://dogtime.com/sitemap-cpt-dog-breed.xml), stages the profiles and images in the ignored `dist/dogtime` directory, and imports the photos into Site E’s Media Library. It preserves captions and alt text and links breed references to the local directory. Run the same command again after an interruption. It reuses cached downloads, retries missing photos, and skips unchanged profiles. A missing photo keeps its source URL and is reported at the end.

New profiles are published on Site E. Matching demo profiles keep their IDs, local overrides and publication settings. Changes to their shared fields create revisions. The Toy Poodle demo becomes [Poodle](http://localhost:8080/site-e/dog-breeds/poodle) in place. If an earlier import created a separate Poodle, the importer archives the untouched copy. Conflicting or edited duplicates are flagged for review.

Open [Find your dog breed](http://localhost:8080/site-e/dog-breeds#breed-finder). Size is an exact filter. Results need at least one selected trait match when traits are selected. Ratings of 4 or 5 count for high preferences, and 1 or 2 for low ones. Missing ratings earn no points. Breeds with more matches appear first, followed by stronger ratings in the requested direction and then alphabetical order. Editors can change the results under **Dog Breeds → Breed ratings** and **Catalog details → Size**.

## Mac multisite testing

For a local network with a main site plus **two test sites**, follow [the Mac multisite guide](docs/mac-multisite.md). After generating `.env`, run:

```sh
sh bin/start.sh multisite
sh bin/verify.sh
```

This creates `http://localhost:8080/site-a/` and `http://localhost:8080/site-b/`, enables ACF across the network, and configures Apache subdirectory routing. The same command can convert the original single-site installation while preserving its content and administrator account. Back up an existing installation before conversion. Subsequent setup runs preserve the network and avoid duplicate sites.

## Start locally as a single site

Requires Docker Engine with Compose v2, Python 3, and a POSIX shell. On macOS or Windows, use Docker Desktop (and WSL or a compatible shell on Windows).

```sh
git clone https://github.com/TerminalDogma/Wordpress-MCP.git
cd Wordpress-MCP
python3 bin/configure.py
# Edit .env to set your admin email and optional site title.
sh bin/start.sh
sh bin/verify.sh
```

Open **http://localhost:8080** and **http://localhost:8080/wp-admin/**. Sign in as `siteadmin` using `WORDPRESS_ADMIN_PASSWORD` from your local `.env` file. Configuration generates random passwords, never prints them, and preserves an existing `.env`. Keep that file private; it is excluded from Git and the Docker build context. Editing the admin password or email in `.env` after installation does not change the existing WordPress account.

ACF is activated during setup. Use **ACF → Field Groups** to create your fields. This uses ACF's official upstream source, not the separate Secure Custom Fields fork. ACF Pro is not included and needs your own license and package.

The web port binds to loopback, and the database has no published port. To use a different port, change both `WORDPRESS_PORT` and `WORDPRESS_URL` in `.env` **before the first setup**. Later URL changes also require updating WordPress's `home` and `siteurl` options.

## Manage the installation

```sh
# WP-CLI commands
docker compose run --rm -T cli plugin list
docker compose run --rm cli user update siteadmin --prompt=user_pass

# Stop without deleting the database or uploaded files
docker compose down

# Restart an installed site
docker compose up -d --wait db wordpress
```

Named volumes retain the database and WordPress files, including uploads. `docker compose down --volumes` **deletes that data**. The setup command can be rerun against the same database; it preserves existing accounts and content and reinstalls the ACF version pinned in the image.

Add project PHP code under `wp-content/mu-plugins/`; it is mounted read-only into WordPress. Use ACF's JSON export or PHP export to keep field definitions in Git. Do not commit database exports, uploads containing private data, credentials, or licensed plugin packages.

## Versions and verification

Pushes to `codex/draft/` branches skip automatic GitHub Actions runs while changes are in progress. When a change is ready for review, use a pull request, push the finished change to a regular branch, or select **Run workflow** in GitHub Actions. Pushes to `main` continue to run the applicable checks.

The WordPress/PHP 8.3, WP-CLI, and MariaDB 11.4 images are pinned by digest in `Dockerfile` and `compose.yaml`. ACF 6.8.10 is pinned to upstream commit `fa4ceb7b2773ac520d9b3c36d7271853bccd7a8f`, and its archive checksum is verified during the build. The image includes WP-CLI and the ACF package, so setup does not need to download plugins at runtime.

`bin/verify.sh` checks the installed database, ACF activation, and a real ACF field write/read. It removes its temporary draft page afterward. GitHub Actions checks fresh single-site and multisite installations, conversion with existing content, ACF on every test site, authenticated dashboards, subsite asset routing, repeat setup, and availability of both amd64 and arm64 image manifests.

The [repeat prototype audit](docs/prototype-audit-repeat.md) records the latest security, performance, and responsive checks. The [first audit](docs/prototype-audit.md) records the initial findings and the local post cleanup.

## Hosting and updates

This is configured for local use. To deploy publicly, select a Docker-capable server or adapt it to a WordPress host, set the real URL, configure HTTPS and a reverse proxy, change `WP_ENVIRONMENT_TYPE` to `production`, and arrange persistent storage and backups. Do not expose the initial WordPress installer on a public address. No hosting account, domain, or public deployment is configured by this repository.

Back up both named volumes before upgrades. Updating a base image alone does not replace WordPress core already stored in the volume; use WordPress's supported core update process and test the result. Update the ACF commit/checksum and rebuild before rerunning setup to change the managed ACF dependency. Check supported upstream versions and security updates regularly; digest pins do not update automatically.

Managed build environments using a private proxy CA can pass it as an optional BuildKit secret:

```sh
docker build --secret id=proxy_ca,src=/path/to/ca-bundle.pem -t wordpress-acf:local .
docker compose up -d --wait db wordpress
docker compose run --rm -T setup
```

### Site designs, People, categories and image previews

MSC 2.0 includes the optional Screening Room theme, four network brands, Movie/TV Show/Episode/Person/Video Game templates, linked cast and crew, reusable categories, and ACF image previews. See [the update and editing guide](multisite-shared-content/docs/presentation.md). Existing shared values and site overrides are retained.

### Search and import content

MSC 1.5 adds keyless TVmaze TV/episode data, Wikidata Movie/Person facts, Wikipedia biographies, and individually licensed Commons images. **Shared Content → Import Content** includes reviewed field selection, persistent attribution and a resumable Show → season → Episode importer. Sources permit commercial reuse under their stated licences; CC BY-SA obligations still apply. Legacy OMDb screens are disabled by default and previously imported content needs review. See [the import and Mac update guide](multisite-shared-content/docs/import-content.md).

### Episode administration

MSC 1.7 opens **Episodes → By TV Show** by default: one row per Show, then season batches, then the selected batch's native Episode list. Counts and search keep large libraries manageable; **All Episodes** remains available for bulk work. Show editors link directly to related Episodes and parent-prefilled creation; native lists honor local overrides while the Shared Content catalog displays global relationships. See [the administration guide](multisite-shared-content/docs/episode-administration.md).
