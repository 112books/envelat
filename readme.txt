=== Envelat – Events and Venue Management ===
Contributors: linuxbcn
Tags: events, calendar, agenda, venue, ical
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.2.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A light events calendar for venues and cultural organisations: repeating events, RSS, iCal and a guided setup.

== Description ==

Envelat publishes the agenda of an organisation that runs activities in its own space or spaces. It is an alternative to The Events Calendar, with an importer for your existing events.

* Events with date, space or external venue, type with colour, price and links.
* Weekly, monthly and yearly repetition, with exceptions.
* Monthly calendar, upcoming and past lists, as blocks or shortcodes: `[envelat_calendar]`, `[envelat_list]`, `[envelat_weather]`.
* RSS feed (`?feed=envelat-rss`) and subscribable iCal calendar (`?feed=envelat-ical`), also by `type` or `space`.
* A YouTube or Vimeo video per event, loaded only when the visitor clicks.
* Shares with the main photo, and describes events for search engines.
* External videos only load when the visitor clicks.
* No ads, no locked features, no tracking, no public credit unless you turn it on.

== Installation ==

1. Upload the plugin and activate it.
2. Fill in the setup form (everything is optional).
3. Add your first event and put the calendar block or `[envelat_calendar]` on a page.

== External services ==

Calendars added by address (Events > Calendars): your server reads the address you give, once a day. Only that address is requested.

Public holidays: off by default. If you turn it on, your server asks the open data portal of the Government of Catalonia (analisi.transparenciacatalunya.cat) for the holidays of a year and a town, and date.nager.at for the holidays of a year and a country outside Catalonia or when the year is not published yet. No visitor data is sent. [Catalan open data licence](https://web.gencat.cat/ca/generalitat/dades-indicadors/dades-obertes/llicencies), [Nager.Date](https://date.nager.at).

Maps: the map of a venue is loaded from openstreetmap.org only when the visitor clicks "Show the map". Coordinates are searched on nominatim.openstreetmap.org only when an administrator ticks the box while saving a venue; the address is sent. [Usage policy](https://operations.osmfoundation.org/policies/nominatim/) and [privacy policy](https://osmfoundation.org/wiki/Privacy_Policy).

The weather forecast is off by default. Only if you turn it on, your server asks a weather service for the forecast of your venues. No visitor data is sent; the address of your website goes in the request. The service is chosen in the settings. In automatic mode, your server first asks OpenStreetMap (nominatim.openstreetmap.org), once per venue, which town the coordinates are in.

* AEMET, Spain (www.aemet.es): the town code is sent. [Legal notice](https://www.aemet.es/es/nota_legal).
* MET Norway (api.met.no): coordinates; CC BY 4.0. [Terms](https://api.met.no/doc/TermsOfService), [privacy](https://www.met.no/en/About-us/privacy).
* Meteocat, Catalonia, only with your own key (api.meteo.cat): town code and key. [API](https://apidocs.meteocat.gencat.cat/).
* DWD through Bright Sky (api.brightsky.dev): coordinates. [Terms](https://brightsky.dev/), [DWD terms](https://www.dwd.de/EN/service/legal_notice/legal_notice_node.html).
* Open-Meteo (api.open-meteo.com, free for non-commercial use only, or customer-api.open-meteo.com with your paid key): coordinates. [Terms](https://open-meteo.com/en/terms).

Videos: if an event has a YouTube or Vimeo address, the player is loaded from youtube-nocookie.com or player.vimeo.com only when the visitor clicks it. [YouTube privacy](https://policies.google.com/privacy), [Vimeo privacy](https://vimeo.com/privacy).

== Frequently Asked Questions ==

= Is data deleted when I remove the plugin? =

Only if you tick "Delete all Envelat data" in the settings.

== Changelog ==

= 1.2.1 =
* Agenda, Programming and Reports sit together in the menu.

= 1.2.0 =
* One look for every Envelat screen in the admin, with a header to move between parts.
* Settings split into sections with a side menu.

= 1.1.0 =
* Weather source of your choice: AEMET, MET Norway, DWD, Meteocat or Open-Meteo.
* The event sheet sits right under the title on the edit screen.
* A dashboard box with the options of each installed module.
* Better on small screens.
* Venues with address, how to get there, accessibility and a map loaded on request.
* Artists and a video for each event, loaded only on click.
* Quarterly repetition and moving dates: weekday of the month, nearest weekday and Easter.
* Start a new series from a date without rewriting past sessions.
* Four ways to show event lists (list, two columns, animated cards, carousel); visitors can switch.
* One "add to my calendar" button (.ics) and icon-only share buttons without third party scripts, iCal subscription, RSS and CSV export.
* Click hooks for your analytics software (GoatCounter or any other).
* Add .ics calendars by address or file, painted apart from the events.
* Choose the first day of the week in the calendar.
* Wheelchair access level per venue, which each event can override.
* Public transport, bike and car parking details per venue, and directions to each space.
* Weather strip in the footer for the main venue, the weather of other venues on their event pages, with own notices for strong wind, heavy rain, storm, snow, heat and frost.
* A public page for each space: capacity, history, equipment, rules and photograph.
* Similar events suggested on each page, and a last-minute notice with dates.
* Event tags, printable event page and frequently asked questions.
* Your own accent colour, and fields you can make required before publishing.
* A clearer event page: facts, synopsis, video, sharing, then age, access and directions.
* Wheelchair access, concrete access features and description per space, plus sign language, subtitles,
  audio description or relaxed session per event, and a contact to ask about access.
* A link to request parking or loading (email, phone or your own form).
* Recommended age per event and an "accompanied minors" notice.
* A compact, single-row search and filter bar.
* A one-line weather strip for the footer: `[envelat_weather view="bar"]`.
* The list block lets you choose the view and whether visitors can change it.
* Holiday and celebration calendars, your own local holidays and, if you turn it on, the official public holidays downloaded by town.
* Organisation details in the setup form; white or dark look.
* Multi-day events shown properly, optional search and filters for visitors, date on event archives, category mapping when importing.
* Photo and summary when an event is shared.
* Managing people and acceptances moved to the Envelat Gestió add-on.
* Event status (cancelled, postponed, sold out), all-day events, structured data, duplicate and "Add to my calendar".

= 1.0.1 =
* Fixed the address of the space pages, which could change with the language of the logged-in user.

= 1.0.0 =
* First version.
