# SEO Audit (seo_audit)

[Deutsche Version](https://github.com/alexwenz/seo_audit/blob/main/README.md)

This addon checks the pages of a REDAXO website for SEO, readability and GEO (findability in generative search systems such as ChatGPT, Perplexity or Google AI Overviews). Editors see a traffic light, a score and plain-language hints for every page. Each hint says what to do and links to the place where you fix it.

The addon checks the HTML that your own installation delivers. To do this, it fetches every page over HTTP from your own instance. It never contacts other servers.

**Status: beta.** So far the addon runs on one website. Until version 1.0.0, checks, weights and the interface for custom checks may still change. The [changelog](https://github.com/alexwenz/seo_audit/blob/main/CHANGELOG.md) lists what has changed. Please [report](#reporting-bugs) bugs and requests.

## What it checks

### Three areas

**SEO**

- Title and description: present, width in pixels as in Google search results, duplicates on other pages
- `<html lang>`, `noindex`, canonical, sitemap, hreflang for multiple languages. On pages set to noindex on purpose in yrewrite, a missing canonical is fine: yrewrite does not output one there.
- `<main>` landmark, exactly one H1, headings without skipped levels, text length
- A visible breadcrumb trail without `BreadcrumbList` (weight 2, warning). JSON-LD and Microdata count. Only `nav`, `ol` and `ul` elements are considered, recognised by a class, ID or `aria-label` containing "breadcrumb", "Brotkrumen", "Navigationspfad", "Pfadnavigation" or "Sie sind hier" (also "you are here"), and they need at least one link. On the start page and on pages without a trail the check does not apply. An invalid JSON-LD block is not reported twice, the finding is dropped then. The finding names the template as the cause and has no edit link, because the web agency adds the markup for all pages at once.
- Headings and link texts that look like file names
- Internal links: present, meaningful link text, no links to offline or deleted articles, no hard-coded absolute addresses
- Images: alt text, quality of the alt text, `width`/`height`, no `loading="lazy"` on the first image
- Videos without `VideoObject` (weight 2, warning): a visible `<video>` or a YouTube (also `-nocookie`) or Vimeo iframe (`src` or `data-src`) in the main area. A `VideoObject` anywhere on the page is enough, nested ones included. The markup comes from the template or the video module. On restricted pages the check does not apply, nor to background videos (`autoplay` and `muted`, without `controls`).
- PDFs: link text and title in the PDF metadata
- Focus keyword, if one is set: found in title, H1, description, first paragraph, URL, a subheading and an alt text; frequency in the text; same keyword on another page

**Readability** (German and English)

- Share of long sentences, long paragraphs, long stretches of text without a subheading
- Share of passive sentences
- Reading ease score after Amstad (German) or Flesch (English), as information only

Readability and passive voice report yellow at most, never red. For other languages the area stays grey.

**GEO**

- The main content is in the delivered HTML and is not loaded later by JavaScript
- The first paragraph after the H1 answers what the page is about
- Sections between H2 headings make sense on their own
- JSON-LD: valid JSON, `@type` present, `Product` with `offers`, publisher on the start page
- A visible date or `dateModified`
- Hints on possible markup (weight 0, info, never costs points): see below

The hints appear when the main area shows one of these signs:

- Contact details (`tel:`, `mailto:` or `<address>`)
- At least two headings that end in "?"
- A visible date
- A price with € or EUR

Each hint names a possible type (e.g. `Organization`, `FAQPage`, `Article`, `Product`). The editors decide whether it fits, the web agency implements it. If the page's structured data already contains a matching type, the hint is dropped.

For every yrewrite domain, the addon also checks whether `robots.txt` blocks known AI crawlers and whether there is an `llms.txt`. On the start page the publisher check (`geo.publisher`) is added. It stays in the GEO area.

Content checks run on `<main>`. If there is none, the selector from the settings applies, otherwise `<body>`.

### Traffic light

Each area has a traffic light. Red means at least one error or blocker, yellow at least one warning. Green means everything that was rated is fine. An area stays grey when there was nothing to rate.

### Points

The score from 0 to 100 is the weighted share of passed checks. Each check has a fixed weight. "ok" counts in full, a warning counts half, errors and blockers count nothing. Info hints and checks that do not apply are left out. The result is rounded to a whole number. The same calculation over the checks of one area gives the area score.

An area only gets a score when at least three of its checks have counted (ok, warning or error). The GEO score often stood at 100 because only two or three checks counted. The sidebar shows "x of y checked" for each area. With too few checks the traffic light stays, the number is left out, and the sidebar says "Too few checks for a number." The total score does not change.

### Blockers

Four checks report a blocker: title missing, page set to `noindex`, H1 missing, JSON-LD is not valid JSON. A blocker caps the total score at 49, and the score of its area as well. This way many small fixes cannot make up for a basic error.

### Errors

While an error is open, for example "Description missing", the total score stays at 79 or lower, and the score of its area as well. Green (80 and up) therefore always means: no open error. When the score sits at the cap, the panel names the errors holding it there. Gains of errors and warnings are calculated as if the other errors (and all blockers) were already fixed. Otherwise, with two open errors, neither would show a gain, because the other one keeps the score at 79. Because an error leads out of the cap, it usually comes before the warnings as the biggest gain.

### Gain

The gain of a check tells you how many points the page wins when this check reaches "ok". It is the difference between two rounded scores: with the check at "ok" and as it is now. The panel, "Tasks" and "Pages" show it as a number with a plus sign, for example "+3". Checks with a gain of 0 get no such label.

While a blocker is open, all gains are calculated as if the blockers were already fixed. For a blocker B, the gain is the score with all blockers at "ok" minus the score with all blockers except B at "ok". Open errors stay open here, so a blocker's gain ends at the error cap of 79. For any other check X, it is the score with all blockers, all other errors and X at "ok" minus the same score without X. So the score only rises by the gain shown once no blocker is left.

"Biggest gain" on "Pages" is the check with the highest gain. On a tie, the worse result wins, then the higher weight, then the alphabetically first ID.

The gains are stored per check in the field `outcomes` of the table `rex_seo_audit_page`. `SeoAudit\Core\Scorer::VERSION` marks the way of calculating (currently 3). Results from older versions show no area scores until the next check. Checked rows with `score_version` 0 come from the older calculation without gains and count as outdated until the next check.

## Editing a finding's block

When a check finds a single place in the content, such as an image, a link, a heading, a paragraph or a sentence, the finding carries the ID of the block (slice) that holds it. The link in the panel is then called "Edit block". It opens the article in edit mode for exactly this block and jumps to it (`content/edit` with `slice_id`, `function=edit` and `#slice<id>`).

Media findings of level warning and error, such as missing alt text, keep "Open in media pool" as the main button. "Edit block" is added as a second button. Notes (level info), for example missing image dimensions, show text only and no link. Findings without a single location (word count, scores, shares) and findings from the template (title, navigation, footer, JSON-LD) keep their previous target. For dataset pages of the url addon, the link opens the block in the profile's article.

To assign findings to blocks, the addon wraps every slice in a start and an end marker through the extension point `SLICE_SHOW`, as HTML comments: `<!--seo-audit:slice:<id>-->` and `<!--/seo-audit:slice:<id>-->`. The comments appear only in audit requests and never reach visitors. The article cache holds a PHP condition for this, guarded by `class_exists()`, so it stays harmless without the addon. On install, update and uninstall the addon clears the article cache (`*.content`), so the markers reach all articles or disappear again. Activating a deactivated addon does not run the installation again: if the addon is deactivated and later reactivated, the block links are missing until the article cache is cleared (System → Delete cache).

The link falls back to the article when

- the block was deleted or moved between the check and the click,
- a minifier or another addon (`OUTPUT_FILTER`) removes HTML comments from the output,
- invalid HTML in a module makes the parser move an element behind the end marker.

If the block links are missing, first check whether a minifier removes comments. Stored results from older versions stay readable. Their links point to the article until the next check.

## Drafts from your own data

For some findings the panel shows a draft. It is an excerpt of the page's own text and is never reworded.

- **Description missing:** The draft comes from the first paragraph after the main heading. It has 155 characters at most and is no wider than the length check allows. It is cut at a real sentence end. Abbreviations like "e.g.", "approx." or "i.e." do not count as a sentence end. If that is not possible, the addon cuts at a word boundary and appends "…". If the paragraph is shorter than 50 characters or ends with a colon, there is no draft.
- **Same title as on other pages:** The draft is the main heading (H1). If the H1 is missing or already part of the title, there is no draft.
- **Link text does not name the target:** The suggestion is the title of the target page, but only for links to your own online pages. External and offline targets get no suggestion.
- **Heading skips a level:** The panel shows the outline of the page as a list. The skipped level is marked "level skipped".
- **Summary below the heading missing:** This shows a fixed before-and-after example.

"Description missing" and "Same title as on other pages" have a "Copy to field" button. It puts the draft into the SEO field of the sidebar (yrewrite, from REDAXO 5.21 and yrewrite 2.12 in `content/edit`). The character count follows along and the focus jumps to the field. Nothing is saved until the editor saves. If the field is missing on the page, for example on the detail page of the SEO audit, the button is hidden. Pages of the url addon show the draft without the button, because their fields live in the YForm dataset.

Without AI there are no drafts for "Too little text", long sentences, passive voice, alt texts and rewriting the first paragraph. Results from older versions show no drafts until the next check.

## Requirements

- REDAXO 5.21 or later, PHP 8.3 or later
- Addons `structure` and `mediapool`
- Your installation must be able to reach itself over HTTP.

The HTML5 parser `masterminds/html5` ships in the addon's `vendor` folder.

The addon detects optional addons by itself:

| Addon | Used for |
|---|---|
| `yrewrite` | domains, article addresses, sitemap and robots setting per article |
| `url` | checking dataset pages (see [url addon](#url-addon)) |
| `cronjob` | nightly run |
| `metainfo` | button "Create 'decorative' field" for the media pool |
| `media_srcset` | reading alt texts the way this addon resolves them |
| `metainfo_lang_fields` | `med_alt` per language |
| `seocheckup` | importing focus keywords (see [Moving from SEO-CheckUp](#moving-from-seo-checkup)) |

## Installation and first run

1. Download the addon from [GitHub](https://github.com/alexwenz/seo_audit) ("Code" → "Download ZIP") and unpack it. Rename the folder `seo_audit-main` to `seo_audit`, move it to `redaxo/src/addons/` and install it in the addon manager. The addon is not available in the REDAXO installer yet.
2. As an admin, open "SEO Audit" → "Overview". On first use it shows a checklist (see below).
3. Click "Set up and check all pages". Keep the window open until the run is done. You can cancel the run and continue later.

The checklist shows:

- whether the addon can fetch each domain. If the server asks for a password or the SSL certificate of a local instance fails, the matching field is right below.
- whether the nightly run is set up and has a usable address. If it is missing, "Create" is already ticked.
- whether a server cron starts the cronjobs. If not, the command for it is shown.
- whether keywords from SEO-CheckUp are waiting. "Import" is ticked in that case.
- which roles may edit articles but have no permission for the SEO audit. Granting it gives them "Use SEO Audit" (`seo_audit[]`). Anyone who should maintain the keyword list also needs `seo_audit[keywords]` from the role administration.
- the question whether there are pages behind a login. With YCom, the locked categories are already selected.

If no domain can be reached, the click sets up nothing. "Skip" ends the setup without changes.

After that, the checklist is at the top of the settings. If something stops working later, for example because the cronjob was switched off, admins see it at the top of the overview. "Stop reporting this" turns such a message off, "Report again" in the settings turns it back on.

For many websites, the same steps are available as a command, see [Console](#console).

After the check, the article editor shows the "SEO Audit" panel on the right, with score, area scores, snippet preview, focus keyword and hints. It sits below "Metadata" and above the yrewrite panels. On first use it is collapsed, but its header already shows the score with the traffic light. If the result is outdated or missing, the header shows "–". REDAXO remembers whether the panel is open or closed, as for the other sidebar panels.

Saving does not check right away, so saving stays fast. When an article is saved, its content changes or its status is switched, the addon queues it for checking. When a media pool file changes, it queues all pages that use the file. The panel also notices by itself when the article, its slices or its yrewrite fields have changed since the last check. The check runs the next time the panel opens, with "Check all pages", or in the nightly run.

The addon also checks offline articles. Checks that depend on the status (for example canonical and sitemap) show "does not apply" for them until the article is online. The panel therefore calls the score provisional and lists these checks.

The addon compares title, description and focus keyword only with pages that are online and belong to the same yrewrite domain. So the offline copy of an article does not cost the original any points. On the copy itself, the duplicate appears as a note without a deduction. If the copy goes online while the original is still online, the duplicate counts for both from their next check. If the copy is meant to replace the original, take the original offline first and then put the copy online.

For a duplicate, the note lists the other pages with category path and ID, and record pages with URL path and record ID. A click opens the page for editing if the user has the permission. At most ten pages are listed. Pages the user may not see are only counted. If the user may not see any of them, only their number is shown. If the pages no longer exist, admins see the names from the time of the check.

### Updating from an older version

New versions can change the tables, for example by adding `profile_id` and a new unique index for the pages of the url addon. An update through the installer runs `update.php` for this. If you replace the files by hand, reinstall the addon in the addon manager afterwards. Results, keywords and the audit key are kept. The update also clears the article cache. Afterwards start "Check all pages" so the findings get their block links. The setup does not appear after an update if pages have already been checked. The checklist is then in the settings.

## The pages in the menu

- **Overview:** the start page. The top shows what needs attention: a missing or failing nightly run, categories protected by YCom that are missing in the settings, and pages that could not be fetched. Below are the score of the website, the five most important tasks, the pages per traffic light colour, the state of the keywords and the result for the whole website (`robots.txt`, `llms.txt`). "Check all pages" starts here.
- **Tasks:** everything that is open, grouped by check, the most important first. Each group says once what to do and how many points it brings per page. When expanded, every page has one row with the location and the "Fix" button.
- **Pages:** all checked pages as a table with score, traffic lights and biggest gain. You can sort it and filter by category, language and page type. A click on a traffic light colour on the overview shows only those pages.
- **Keywords:** the keyword list of the project and which page belongs to which keyword.
- **Settings:** admins only, see below.

Everyone only sees pages they have permission for in REDAXO. If you may not see all of them, the overview shows "Score of your pages" instead of "Website score".

## Settings

"SEO Audit" → "Settings", admins only:

- **Setup:** the checklist from [Installation and first run](#installation-and-first-run).
- **Thresholds** and **Readability:** pixel widths for title and description, minimum text length, keyword density, sentence, paragraph and section lengths, share of long sentences and passive sentences. An empty field means the default value shown next to it.
- **Areas and main content:** protected categories (see [Protected areas](#protected-areas)), offline articles that may be linked (link list), categories and templates without length check, selector for the main content. You only need the selector if your pages have no `<main>`. Allowed are `tag`, `#id`, `.class`, `tag.class` and `tag#id`. Links to the offline articles in the link list do not count as "link to offline article", for example for a login area that is offline on purpose and forwarded by the project. The setting takes effect with the next check.
- **URLs and hosts:** a base URL per yrewrite domain, for example `www.example.com = https://www.example.com`. The field usually stays empty, see [Multiple domains](#multiple-domains). Also other hosts whose links count as internal.
- **Alternative texts of images:** source of the alt texts. "Automatic" uses `media_srcset` if it is available, otherwise the media pool field `med_alt`. With "Custom field" you name the fields for alt text and "decorative" yourself.
- **Access to the website:** user name and password for HTTP Basic Auth on the server, for example on a preview stage. Also the switch "Do not verify the SSL certificate of this instance".
- **Server load:** pause after each page of a run, in milliseconds. The default is 200, 0 turns the pause off.
- **Structure:** switch for the "SEO" column in the structure list. It shows the score of each article and, for each category, how many online pages including subcategories have errors or warnings. A click leads to the detail page or the filtered list under "Pages". Grey means out of date, a dash means no result. The default is "on"; the column is visible to everyone with the permission `seo_audit[]`.
- **Generate new audit key** (see [Security](#security)).

## Multiple domains

The addon checks the pages of all yrewrite domains, no matter which domain the backend runs on. No setting is needed for this.

- The request goes to your own installation. The domain it is meant for is named in the signed header `X-Seo-Audit-Domain`. The addon sets its host in `$_SERVER` before yrewrite selects the domain. The url addon and your templates then see this host as well.
- A local copy also checks domains whose name points to the live website. The live website is not fetched.
- Rules in the `.htaccess` that only apply to a certain host do not take effect for this request. If that matters, enter the domain with its own URL under "Base URL per domain". The URL must lead to this installation. A preview with its own database does not recognise the check key, and its content would be checked instead.

## Protected areas

The addon also checks pages behind a login (members' area, professionals only). For this, the project's gate has to let audit requests through. In addition, the addon has to know that the page is protected. These are two separate steps.

### Letting audit requests through

Every audit request carries a short-lived token in the header `X-Seo-Audit`. `SeoAudit\Redaxo\AuditRequest::isAuditRequest()` returns `true` only if all of this is true:

- The request runs in the frontend and is a GET request.
- The token is signed with the audit key of this installation and has not expired. A token is valid for 600 seconds at most. The renderer issues it for 300 seconds.
- The token is bound to exactly the origin and path of this request. If the request names another yrewrite domain in the header `X-Seo-Audit-Domain`, the token is only valid for that domain.
- There is no `article_id` or `clang` parameter in GET, POST, REQUEST or cookies.

Add the check where your gate redirects:

```php
// boot.php of a project addon or the theme
if (rex::isFrontend()) {
    rex_extension::register('PACKAGES_INCLUDED', static function () {
        $protectedCategoryId = 12;
        $loginArticleId = 34;

        $article = rex_article::getCurrent();
        // getPathAsArray() does not include the article's own category: getCategoryId() covers its start article.
        if ($article === null
            || (!in_array($protectedCategoryId, $article->getPathAsArray()) && $article->getCategoryId() !== $protectedCategoryId)) {
            return;
        }
        if (project_login::isLoggedIn()) { // your existing check
            return;
        }
        // Let audit requests of SEO Audit through
        if (rex_addon::get('seo_audit')->isAvailable() && \SeoAudit\Redaxo\AuditRequest::isAuditRequest()) {
            return;
        }
        rex_redirect($loginArticleId);
    });
}
```

The addon adds the headers `Cache-Control: private, no-store` and `X-Robots-Tag: noindex` to the response to an audit request. If a template blocks offline articles itself, add the check there in the same way.

### Reporting a protected page

The addon does not detect protected pages by itself. There are two ways to tell it:

1. In the settings, choose the categories under "Protected categories". Subcategories are included.
2. Use the extension point `SEO_AUDIT_PAGE_ACCESS`, for example for gates based on templates or YCom permissions.

`SEO_AUDIT_PAGE_ACCESS`:

- **Subject:** `'public'`
- **Return:** `'restricted'` for a protected page, otherwise the subject unchanged
- **Parameters:** `type` (`'article'` or `'url'`), `article_id`, `clang`. For pages of the url addon also `profile_id` and `data_id`. In that case `article_id` is the article of the url profile.

```php
rex_extension::register('SEO_AUDIT_PAGE_ACCESS', static function (rex_extension_point $ep) {
    $article = rex_article::get((int) $ep->getParam('article_id'), (int) $ep->getParam('clang'));
    if ($article !== null && (int) $article->getTemplateId() === 7) {
        return 'restricted';
    }

    return $ep->getSubject();
});
```

If the page is already in a protected category from the settings, the addon does not call the extension point.

On protected pages, the checks for title, description, `<html lang>`, indexing, focus keyword and GEO show "does not apply". Content, images, links and readability are checked as usual. One extra check warns when a protected page can be indexed or is listed in the sitemap.

## Statistics and cache addons

The addon does not exclude audit requests from statistics by itself. Audit requests send the user agent `seo_audit-bot/<version>`. The `statistics` addon (tested with version 3.7.7) detects this user agent as a bot and counts the request in its bot statistics, not as a visit. For other statistics tools, filter by this user agent or use `AuditRequest::isAuditRequest()`.

For proxies and browser caches, the addon sets `Cache-Control: private, no-store` on every response to an audit request. A page cache inside REDAXO that stores finished pages may not look at this header. Such a cache must not store responses for which `AuditRequest::isAuditRequest()` returns `true`. Otherwise the content of a protected page ends up in the cache and is shown to visitors without a login.

## url addon

With the `url` addon, the addon also checks dataset pages, for example single products or events.

- A page is a root row of `rex_url_generator_url`, meaning neither a structure row nor a user path row. Its key is profile, dataset and language. The url addon's row ID changes on every regeneration, so it is not used.
- Like an article, the page is fetched from your own installation or from the address entered in the settings. The host must belong to a yrewrite domain. The addon never fetches the host stored in the url row directly. After a database dump import, that host often still points to the source environment.
- Status, robots setting, template and category come from the profile's article. Address and sitemap flag come from the url row.
- Saving a dataset queues its pages. Deleting a dataset removes their results.
- If the url row of a page with a focus keyword or synonyms is missing, the page stays in the list with the note "This page no longer exists." This way the keyword is not lost when the row is only missing for a while. Without a keyword and synonyms, the result is removed.
- If the profile no longer exists, the next full run removes the results.

Dataset pages have no panel in the article editor. They appear under "Pages" and open on the detail page (`seo_audit/page`). Anyone who may view the YForm table may see them. Anyone who may edit the table may change the focus keyword.

## Nightly run and console

### Cronjob

With the `cronjob` addon, the setup creates a cronjob:

- Type "SEO Audit: check pages", every night at 3:00
- Scope "New and changed pages"
- Environments backend and script, with a detected server cron only script
- Maximum duration 300 seconds

You change time, scope and maximum duration in the cronjob list. An empty, invalid or 0 value means 300 seconds. The cronjob never runs without a limit. If PHP has a `max_execution_time`, the run uses at most 80 % of it. Pages that do not get their turn follow in the next run.

A run first removes results of pages that no longer exist. Then it queues the pages and checks them. Last, it checks `robots.txt` and `llms.txt` if there is still time.

With the scope "New and changed pages" the cronjob checks:

- pages without a result
- pages that have changed since the last check
- pages that could not be reached last time: per run at most 50 or one thirtieth of all pages, whichever is more
- pages checked with an older rating or a different keyword list
- one thirtieth of all pages, starting with those checked longest ago

It does not notice changes to templates and modules right away. Start "Check all pages" in the overview after such changes. With the scope "All pages" the cronjob checks everything every time.

The script environment applies when the server's cron starts the cronjobs. Add this command to the cron, for example every five minutes:

```bash
php redaxo/bin/console cronjob:run
```

Without it, the cronjob runs in the backend environment. It then attaches to a backend page request and makes that request take longer. The maximum duration limits this wait. The page request keeps the session open, so the same editor's other tabs wait as well until the run ends.

Uninstalling the addon removes the cronjob entry. If you only deactivate the addon, the cronjob type is no longer known, and the cronjob reports "Class … not found" every night. Delete the entry in the cronjob list before you deactivate the addon.

### Console

```bash
php redaxo/bin/console seo_audit:check
php redaxo/bin/console seo_audit:check --article=12 --article=15
php redaxo/bin/console seo_audit:check --article=12 --clang=2
php redaxo/bin/console seo_audit:check --changed
php redaxo/bin/console seo_audit:check --max-seconds=600
```

- No option: all pages
- `--changed`: new and changed pages, like the cronjob
- `--article=ID`: only this article, can be repeated, in all languages
- `--clang=ID`: with `--article`, only this language
- `--max-seconds=N`: time budget for the run, not with `--article`. The default is 0, which means no limit. No limit is only possible on the console.

`seo_audit:setup` sets up the addon without questions and then checks new and changed pages, which means all of them the first time. The command creates the nightly run, imports keywords from SEO-CheckUp and adds categories locked in YCom. You can repeat it, it creates nothing twice.

```bash
php redaxo/bin/console seo_audit:setup --dry-run
php redaxo/bin/console seo_audit:setup
php redaxo/bin/console seo_audit:setup --protected=12 --role=3 --no-check
```

- `--dry-run`: only show the checklist, change nothing
- `--no-cron`: do not create the nightly run
- `--no-import`: do not import keywords
- `--no-check`: do not check the pages afterwards
- `--protected=ID`: category behind a login, can be repeated. Categories already entered are kept.
- `--role=ID`: role that gets the permission `seo_audit[]`, can be repeated

The command ends with exit code 1 as long as there is a problem or the nightly run is missing. With `--no-cron`, the missing run does not count.

Cronjob and console only fetch over `https`. What counts is the "Website URL" in the REDAXO system settings. If it still says `http`, it is enough that the same host is entered with `https` in yrewrite. Other yrewrite domains do not count, otherwise a local copy would check the live website. If a domain has an entry under "Base URL per domain", that entry applies to it. For articles that belong to no domain, the "Website URL" always applies. If even one domain would be fetched without `https`, the run stops and the message names it. With `--article`, the command ends with an error code when a page could not be checked. The run over all pages does so when the check of `robots.txt` and `llms.txt` fails.

## Moving from SEO-CheckUp

The `seocheckup` addon stores one focus keyword per page in the column `seocu_keyword` of `rex_article` and, if present, `rex_url_generator_url`. As long as it holds keywords that are not imported yet, the setup offers them.

1. Keep "Import" ticked during the setup, or tick it later in the settings. Pages that already have a keyword in SEO Audit stay unchanged. Each page gets one keyword at most. For pages of the url addon, the keyword of the root row wins, otherwise the first non-empty one by row ID. Imported pages are queued for checking.
2. Then uninstall `seocheckup`. Its uninstall removes the columns from `rex_article` (tested with version 1.7.0).

## Custom checks

Projects can add their own checks, for example for a module whose markup the addon does not know. Use the extension point `SEO_AUDIT_CHECKS` for this.

- **Subject:** `list<CheckInterface>`, filled with the default checks (`DefaultChecks::all()`)
- **Parameter:** `ref` (`SeoAudit\Core\PageRef`), the page being checked
- **Return:** the list, extended with your own checks

The addon only accepts items that implement `CheckInterface`. If a check uses an ID that is already taken, it is dropped (the earlier one wins) and noted in the system log. If a callback throws an exception or returns no list, the default checks apply and the audit continues. The same happens when the addon would have to drop every item of the list. A list that is empty on purpose stays empty.

Start the ID with a project prefix (`project.download_title`) so it does not clash with future default checks.

### Minimal example

Register the check in a `boot.php` or include file of your project. Put the class where the autoloader finds it:

```php
if (rex_addon::get('seo_audit')->isAvailable()) {
    rex_extension::register('SEO_AUDIT_CHECKS', static function (rex_extension_point $ep) {
        $checks = $ep->getSubject();
        $checks[] = new project_seo_demo_check();

        return $checks;
    });
}
```

```php
use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

final class project_seo_demo_check extends AbstractCheck
{
    public function id(): string { return 'project.demo'; }
    public function group(): Group { return Group::Content; }
    public function weight(): int { return 1; }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        // Find elements with a class in the main area, without regex on HTML:
        $boxes = $doc->byClass($main->element, 'teaser', 'div');
        if ($boxes === []) {
            return [$this->finding(Severity::Na, 'none')];
        }

        return [$this->finding(Severity::Ok, 'ok')];
    }
}
```

A check always returns at least one finding: `Severity::Ok` on success, `Severity::Na` when there is nothing to check. You set a fix target with `FixTarget::media($file)`, `FixTarget::article($id)` or `FixTarget::CONTENT`. The group (`Group`) decides the area: `Meta`, `Index`, `Content`, `Media` and `Keyword` count towards SEO, `Readability` towards readability, `Geo` towards GEO.

### Read the document, never change it

All checks of a page share one `Document`. It collects links and images once per scope and caches them. Checks may therefore only read the `Document` and its DOM nodes (such as `$main->element`). If you change or remove nodes, the results of all following checks are wrong. For text without certain elements, use `Document::textWithout($scope, ['nav', 'footer', '[hidden]'])`. It works on a copy and accepts tag names as well as `[attribute]` and `[attribute=value]`.

### Replacing default findings

If your check reports the same thing more precisely than a default check, editors should not see it twice. For this, your check also implements `SeoAudit\Core\Check\SupersedesFindings`:

```php
final class project_seo_demo_check extends AbstractCheck implements SupersedesFindings
{
    public function supersedes(): array
    {
        return ['content.filename_text'];
    }
    // ...
}
```

The addon then removes every finding of the named default checks whose location (`locator`) matches the location of a warning, error or blocker of your check. Case, whitespace and soft hyphens do not count in the comparison. If nothing is left of the default check, it counts as "does not apply" and no longer affects traffic light and score. So set the `locator` of your findings to the text that the default check reports as well.

### Texts

The message key follows the pattern `seo_audit_<id>_<case>`, with the dot of the ID turned into an underscore. `$this->finding(Severity::Ok, 'ok')` in `project.demo` gives `seo_audit_project_demo_ok`. Put the texts in a language file of your project, one per backend language. `{0}`, `{1}` stand for the finding's parameters in their order. Optionally, `seo_audit_task_<id>` labels the group on the "Tasks" page, and `seo_audit_task_<id>_howto` says there in one sentence what to do.

For the panel there are three more keys per message key:

- `<messageKey>_title`: short title of the entry, e.g. `seo_audit_project_demo_none_title`
- `<messageKey>_title_plural`: short title for several locations, `{0}` is the number
- `<messageKey>_explain`: explanation shown once above the list when there are several locations. The action part starts with the marker from the language key `seo_audit_explain_howto` (German „So geht’s:“, English ‘How to fix it:’) and is shown in bold.

Optionally, a finding shows an example if the language keys `<messageKey>_example_before` and `<messageKey>_example_after` exist (before and after).

If the keys for title and explanation are missing, the panel shows the first sentence of the message. The explanation only appears if every finding of the message has a `locator`.

### Context of a location

With the `context` parameter of `finding()` you give a location the nearest heading before it. The panel shows it below the name of the entry as "under '…'". For images and links the value is ready: `Image::$context` and `Link::$context` contain the last visible heading before the element in the checked area, cut to 80 characters. A link inside a heading gets that heading. The default checks for images and links pass the value on.

### What custom checks should use

From `lib/Core`, custom checks should only use these public classes: `CheckInterface`, `AbstractCheck`, `SupersedesFindings`, `Finding`, `Severity`, `Group`, `FixTarget`, `Document`, `MainArea`, `PageSnapshot`, `CheckContext` and `SeoAudit\Core\Check\Content\FilenameLikeText`. `FilenameLikeText::matches($text)` tells you whether a text looks like a file name. The method is pure and stays stable. `$c->media->resolve($src)` maps an image source to a media pool file. `Document::byClass()` finds elements by a whole class token. Selectors with combinators are not available.

## Access through the "api" addon

If the addon [`api`](https://github.com/FriendsOfREDAXO/api) is installed (it needs YForm and YRewrite), the results are available as JSON, for example for a dashboard covering several websites. All requests are read-only and never start a check.

| Address (`GET`) | Content |
|---|---|
| `/api/seo_audit/status` | Summary of the website: score, pages per traffic light colour, pages out of date, last check. Counts online pages only. |
| `/api/seo_audit/pages` | all pages with score, traffic lights and biggest gain, as under "Pages" |
| `/api/seo_audit/findings` | the same plus the findings of each page with explanation, location and draft. With `id` only one page. |

Create the token under "API" → "Token" and send it as the header `Authorization: Bearer …`. Each request has its own permission named after the route, for example `seo_audit/status`.

- **Parameters:** `clang` (id or code, empty = all languages), `type` (`article` or `url`), `red=1` (only red lights), `online=1` (only online pages, for record pages the article of the profile counts), `page` and `per_page`. For `pages` also `category`, `sort` and `dir`, for `findings` also `id` and `profile`. Invalid values return status 400. "API" → "OpenAPI" describes all parameters.
- **Lists** are returned as `data` and `meta` (`page`, `per_page`, `total`).
- **Missing values** are `null`, not 0, for example the score of a redirect.
- **Request from the server:** `api` does not allow requests from a browser on another domain. Fetch the data with PHP; this also keeps the token on the server.
- **Language of the texts** is the default language from the REDAXO system settings.
- **Permissions:** a token applies to the whole website; category and language permissions have no effect here. `pages` also contains names and focus keywords of offline pages and protected areas as well as the address of the backend; `findings` adds text excerpts. Only grant these permissions if the other side may see this. For a summary, `seo_audit/status` is enough.
- **Status 401 despite a valid token:** if the response contains `required_scope`, the token lacks this permission. Otherwise the server is often the cause: some Apache servers do not pass the `Authorization` header on to PHP. The README of `api` contains the lines needed in the `.htaccess`.

A response of `status` looks like this:

```json
{
  "generated_at": "2026-12-16T09:30:00+01:00",
  "addon_version": "1.0.0-beta9",
  "light": "red",
  "score": 81,
  "pages": { "total": 120, "red": 3, "yellow": 41, "green": 70, "unchecked": 6, "stale": 4 },
  "open_findings": 188,
  "possible_gain": 9,
  "last_checked_at": "2026-12-16T03:12:40+01:00",
  "site": { "checked_at": "2026-12-16T03:00:02+01:00", "warnings": 1 }
}
```

| Field | Meaning |
|---|---|
| `light`, `lights` | `red`, `yellow`, `green` or `grey` (no result). `light` is the worst traffic light. |
| `score`, `possible_gain` in `status` | average of the pages with a current rating |
| `pages.unchecked` | pages without a result: not checked yet, redirect or not reachable |
| `pages.stale`, `stale` | content or rating has changed since the last check |
| `open_findings` | number of checks with a finding, not of individual places. In `status` only from pages with a current rating |
| `site` | check of `robots.txt` and `llms.txt` across all domains, `null` without a check |
| `state` | `ok`, `redirect`, `unreachable` or `never_checked` |
| `online` | always `true` for pages of the url addon |
| `severity` | `warning`, `error` or `blocker` (prevents the page from being found) |

## Privacy

The addon stores no personal data, not even who started a check. Per page it stores, among other things, the last result, title and description, the focus keyword with synonyms and the media files used. The project's keyword list has a free-text note field per entry (`rex_seo_audit_keyword.note`). Do not enter personal data there. A new check overwrites the old result. Locations contain text snippets of the page, such as headings, link texts and alt texts. For protected pages, this means snippets from the protected area are stored in the database.

Results are deleted:

- right away when an article, a category with its content, a language or a dataset of the url addon is deleted in the backend. Deletions through the frontend, the REST API or an import are cleaned up by the next full run.
- in the next full run ("Check all pages", cronjob, console without `--article`) for all pages that no longer exist. Dataset pages with a focus keyword or synonyms whose url row is missing are kept (see [url addon](#url-addon)).
- completely on uninstall, together with all settings

Audit requests only go to your own installation and to the base URLs from the settings. The addon does not send page content to other services.

## Security

**Audit key.** The tokens of audit requests are signed with a secret key (HMAC-SHA256). It is stored in `rex_config` as `seo_audit/token_secret`, together with the server address it was created for. When you copy the database to another environment, the server address no longer matches. The next audit request then creates a new key by itself. If you suspect misuse, "Generate new audit key" in the settings replaces it at once. The key is still contained in every database dump and every backup. Anyone with a dump of the live database can create tokens for the live site with it until a new key has been created there. Handle dumps accordingly.

**Basic Auth password.** The password for the access protection is stored in plain text in `rex_config`, and so also in dumps and backups. The backend never shows it. The addon sends it only over https and only to the server address or a base URL entered in the settings. Create a separate technical account for this.

**"Do not verify the SSL certificate of this instance".** Only for local instances whose certificate cannot be verified, for example with a self-made certificate authority. The switch only applies to the server address from the system settings. For entered base URLs, verification always stays on. On a live website, leave the switch off.

**Fetch targets.** The addon only fetches addresses it knows itself: the server address, the yrewrite domains and the base URLs from the settings. It does not follow redirects. It never takes addresses or hosts from request parameters. The domain a request is meant for is named in a header that is covered by the token's signature.

**Backend.** All write actions use POST with a CSRF token and a permission check. The settings are for admins only.

## Limits

- Behind a proxy that terminates TLS, Symfony must know the proxy as trusted. Otherwise `isAuditRequest()` sees `http` instead of `https`, the origin does not match, and protected pages stay closed. REDAXO has no setting of its own for this. Call `Symfony\Component\HttpFoundation\Request::setTrustedProxies()` early in your project.
- Without yrewrite, protected pages cannot be checked. The core serves them under `index.php?article_id=…`, and `isAuditRequest()` refuses requests with `article_id`.
- The addon sees the delivered HTML. Anything loaded later by JavaScript is missing from the check.
- A video behind a consent manager is often only a placeholder in the HTML. The check "Video without markup" does not detect it then.
- Pages larger than 5 MB are not checked. A request waits 15 seconds at most.
- Readability is available for German and English. Passive voice is detected by word patterns and therefore only reports yellow.
- The addon does not check external links, because that would mean requests to other servers.
- The selector for the main content only knows simple forms without combinators.
- Block links need the slice comments in the audit request. If a minifier removes them, the links open the article.
- With `--article`, the console only checks articles, not dataset pages of the url addon.

## Reporting bugs

Please open an [issue on GitHub](https://github.com/alexwenz/seo_audit/issues). This information helps:

- versions of REDAXO, PHP and the addon
- installed addons from the table under [Requirements](#requirements)
- wording of the message and the HTML of the place it refers to
- for "The page could not be checked" or an error in the backend, the entry from "System" → "Log files"

Remove passwords, personal data and content from protected areas first.

## License

MIT, see [LICENSE](https://github.com/alexwenz/seo_audit/blob/main/LICENSE). Author: Alex Wenz.
