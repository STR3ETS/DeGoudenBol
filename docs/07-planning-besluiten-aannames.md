# 07 – Planning, open besluiten en werkaannames

## 1. Releases

| Datum | Release | Wat er dan werkt |
|---|---|---|
| vr 2 okt 2026 | Besluiten en kick-off | Besluiten 1, 2, 5 genomen; stack en hergebruik pizzaplatform bevestigd; tokens en hosting staan |
| ma 12 okt 2026 | **Release 1: Inschrijving** | Publiekssite basis, aanmelden met plekken per provincie, betalen en factureren, portaal met profiel, backoffice, rollen en 2FA |
| wo 28 okt 2026 | Proefrun testketen | Echte panelleden en proefmonsters door de hele keten t/m publicatie op acceptatie |
| vr 30 okt 2026 | **Release 2: Testketen** | Inname, kluis, panel-app, scorecontrole, vier-ogen, rankingengine, provinciepagina's, profielen, vertrouwelijk rapport |
| zo 1 nov 2026 | Start beoordelingen | Eerste sessies; publicatiebatches op vaste dagen |
| ma 7 dec 2026 | **Release 3: Campagne** | Badges met verificatie, socialkits, persberichten, cadeaubonnen met QR en scan-app, sponsorplaatsingen, goede doelen |
| wo 9 dec 2026 | Ketentest cadeaubonnen | Claim, uitgifte, verzilvering met echte telefoons bij twee proefondernemers |
| di 15 dec 2026 | **Release 4: Finale** | Bevriezing, beslisrondes, geplande publicatie, finaleronde; loadtest geslaagd |
| do 17 dec 2026 | Laatste testdag (voorstel) | Daarna verwerken en beslisrondes |
| vr 18 dec 2026 | Bevriezing | Definitieve Top 10; alle assets klaar onder embargo |
| ma 21 dec 2026 | **Hoofdpublicatie** | Top 10 en provinciewinnaars live; kits, mails en bonnenactie starten |
| wo 23 dec 2026 | Finaletest (voorstel) | Blind en vanaf nul, één testdag |
| ma 28 dec 2026 | Laatste verzilverdag | Bonnen vervallen automatisch |
| di 29 dec 2026 | Landelijke uitslag (voorstel) | Vóór de drukste verkoopdagen |
| ma 1 feb 2027 | Bakkers Academie live | Cursusdagen boeken en betalen |

Grootste risico: late besluiten. Iedere week vertraging op besluit 2 schuift release 1 één op één mee.

## 2. Wat Bennie moet aanleveren

| Wat | Wanneer |
|---|---|
| Besluiten 1, 2 en 5 | vr 2 okt 2026 |
| Definitieve teksten en beeld voor de publiekssite | wo 7 okt 2026 |
| Deelnamevoorwaarden en privacyverklaring (jurist) | vr 9 okt 2026 |
| Panel, testlocatie en labelprinter voor de proefrun | vr 23 okt 2026 |
| Actievoorwaarden cadeaubonnen, juridisch getoetst | vr 27 nov 2026 |
| Persberichttemplates en mediacontacten per provincie | vr 4 dec 2026 |
| Boekhoudpakket + btw-tarief per product (boekhouder) | vóór kick-off |

## 3. Open besluiten met advies en mijn werkaanname

Zolang een besluit open is, bouw ik volgens het advies uit de briefing en maak ik het alternatief mogelijk als instelling waar de briefing dat vraagt.

| Nr | Besluit | Advies briefing | Nodig vóór | Werkaanname in de bouw |
|---|---|---|---|---|
| 1 | Sluitingsdatum Voorlijsten en datum finale | Laatste testdag do 17 dec, bevriezing vr 18 dec, finaletest wo 23 dec, landelijke uitslag di 29 dec | vr 2 okt | Datums als editie-instellingen met deze defaults |
| 2 | Deelnamemodel en capaciteit: A (10 pakketten vooraf) of B (basisprijs, max 50, promotiepakket na bevriezing) | B met 50 plekken | vr 2 okt | Beide modellen ondersteund via `participation_model`; B is default; pakketcatalogus + rechtenmatrix generiek |
| 3 | Cadeaubonnenplicht alleen voor Definitieve Top 10? | Ja, in de deelnamevoorwaarden | ma 5 okt | Campagne wordt automatisch aangemaakt voor Top 10-entries |
| 4 | Panel: samenstelling, omvang, vergoeding, onafhankelijkheid | Pool met rooster; min 6 kaarten per monster; vaste vergoeding per sessie; namen pas na editie openbaar | vr 9 okt | Panelpool + rooster; `show_panel_after_edition = true` |
| 5 | Aanleveren, aankoop of mystery shopping | Aanleveren op tijdslot | vr 2 okt | `logistics_mode = delivery`; aankoopopdracht als alternatief pad, later uitgewerkt |
| 6 | Welke uitslagdetails openbaar | Rang + eindcijfer ≥ 5,0; deelscores alleen Definitieve Top 10; rapport vertrouwelijk | vr 16 okt | Instelling `public_subscores_scope = top10_final` |
| 7 | Hertest, bezwaar, correctie | Bezwaar alleen procedureel, binnen 3 werkdagen via portaal; twee beslissers buiten panel/registratie; hertest alleen bij erkende fout | ma 5 okt | Bezwaarformulier in portaal; correctiedossier met twee goedkeuringen |
| 8 | Grondslag 10%-reservering | 10 % van ontvangen bedragen excl. btw uit deelname en sponsoring; naar het doel van de betaler; Academie telt niet mee | ma 5 okt | `charity_basis = received`, vlag per factuurregel |
| 9 | Publieksprijs in 2026 | Niet in 2026 | vr 30 okt | Niet bouwen; module-stub in de domeinstructuur |
| 10 | Campagneprijs op zichtbaarheidsscore | 2027, nooit gekoppeld aan productranking | vr 30 okt | Niet bouwen |
| 11 | Techniek unieke QR-codes en verzilvering | Eigen platform, één keten | vr 30 okt | Zoals doc 04 §8 |
| 12 | Merkrichtlijnen, badges, geldigheid | Geldig tot uitslag 2027, jaartal altijd zichtbaar; Deelnemerbadge tot 21 dec | vr 13 nov | Geldigheid per erkenningstype als instelling |
| 13 | Landelijke lijst Top 5 of Top 10 | Top 5 | ma 5 okt | `national_list_length = 5` |
| 14 | Beoordelingsmodel 8 onderdelen of 10 criteria | 8 onderdelen, 100 punten | ma 5 okt | Geversioneerd model; placeholder-verdeling in doc 03 tot dossier er is |
| 15 | Welke oliebol en hoeveel stuks | Alleen met krenten en rozijnen; 8 stuks | ma 5 okt | Instellingen `product_variant`, `pieces_per_entry` |
| 16 | Ketens met meerdere vestigingen | Eén inschrijving per productielocatie | ma 5 okt | Unieke index `(edition_id, company_id)`; verkooppunten als `locations` |
| 17 | Provinciewinnaar die niet naar de finale kan | Finaleplek naar nummer 2; titel blijft bij nummer 1 | ma 5 okt | `finalist_fallback = next_in_line` |
| 18 | Sponsorcatalogus vast of maatwerk | Vaste producten tegen dossiertarieven; maatwerk alleen partners/hoofdsponsor | vr 9 okt | Productcatalogus met `custom`-product |
| 19 | Test- en rekeninstellingen | 3 uur, 6 kaarten, 8 monsters per sessie, rang op cijfer met één decimaal | vr 16 okt | Defaults in editie-instellingen; bijstellen na proefrun |
| 20 | Publicatieritme | Di en vr 12:00; geen tussenstanden na vr 11 dec; 21 dec twaalf provincies op vaste tijden | vr 16 okt | Instellingen `publication_schedule`, `quiet_period_from`, `province_reveal_schedule` |
| 21 | Klantreacties met sterren op profielen | Niet in 2026 | vr 16 okt | Niet bouwen |
| 22 | Externe borging van de uitslag | Ja: wekelijks laatste hash naar notaris/toezichthouder | vr 30 okt | Hashketen bouwen; export-command voor de hash |

Intern vóór kick-off: stack bevestigen en bepalen wat uit het pizzaplatform komt. Zolang de pizzaplatform-code er niet is, bouw ik login/2FA, portaal-layout, media-upload, Mollie/orders/facturatie, mailtemplates en CMS-blokken zelf in Laravel; die zijn later inwisselbaar.

## 3a. Briefing 29 oktober 2026 (Bennie, voor Boyd · Eazyonline)

Een nieuwe uitvoeringsbriefing ("Technische briefing platform & sponsoring", versie 1.0) en het officiële rapportsjabloon zijn op 30 okt verwerkt. Waar de briefing een eerder besluit of advies verandert, geldt de briefing.

| Onderwerp | Was | Nu (briefing 29 okt) | Waar in de app |
|---|---|---|---|
| Deelnameprijs (besluit 2) | Placeholder EUR 745 | Standaard EUR 150; actieprijs EUR 75 (50%) na goedgekeurde socialmedia-actie | Pakket bij Geld > Pakketten; `discount_percentage`, `discount_hold_days` |
| Aanleveren (besluit 5, 15) | 8 stuks, alleen tijdslot | 20 oliebollen in doos of zak; zelf brengen op tijdslot of ophaalservice op vrijdag (EUR 45 voorrijkosten) | `pieces_per_entry` = 20; Testdagen > Ophaalvrijdagen en Ophaalservice; `pickup_fee_cents`, `change_deadline_hours` |
| Beoordelingsmodel (besluit 14) | Placeholder-verdeling | Acht onderdelen uit het rapport: smaak 25, structuur en luchtigheid 20, versheid 15, vulling en verhouding 15, uiterlijk 10, geur 5, vetopname en mondgevoel 5, totaalindruk 5 | Beoordelingsmodel versie 2 (migratie) |
| Landelijke lijst (besluit 13) | Top 5 | Top 10 | `national_list_length` = 10 |
| Publicatieritme (besluit 20) | Di/vr-batches met Voorlijst | Ranglijst geheim tot de hoofdpublicatie; persoonlijk rapport binnen 3 dagen na de keuring | `ranking_secret_until_publication` (aan), `report_due_days` = 3 |
| Vertrouwelijk rapport (doc 04 §4) | Alleen onder 5,0 | Persoonlijk rapport voor iedereen, als pdf te bewaren | Uitslag > Persoonlijke rapporten; portaal `/portaal/rapport` |
| Sponsorcatalogus (besluit 18) | Vijf producten | Basis sponsor 250, Deelnemerspartner 50 (+25), Top 10 partner 450 (+75), provinciale partner, landelijke partner en hoofdsponsor op maat | `/sponsoring`, `/sponsoring/aanmelden`, sponsoromgeving `/sponsor` |
| Organisatie | Placeholders | Nederlands Test Instituut, Voorstraat 14, 6702 DC Wageningen, KvK 42193967, contact Betsy | `config/commerce.php` (issuer), voorwaarden en privacy |
| Mails | Laravel-standaard | Huisstijl uit "Emailtemplate Uitslag" | `resources/views/vendor/mail`, `App\Support\Mail\GoldenMail` |

| Openingsactie (Bennie, 30 okt) | Keuze standaardprijs EUR 150 of kortingsactie EUR 75 | Tijdelijk één prijs: EUR 75 in plaats van EUR 150, direct betalen, geen socialmediabewijs. Optie: voor EUR 50 extra ook de naturel oliebol laten testen (introductieprijs). Bedragen excl. btw | Editie > Prijzen, korting en ophaalservice: `opening_offer_cents` (7500) en `plain_addon_cents` (5000); 0 zet ze uit, dan komen standaardprijs en kortingsactie terug. Tarief "Openingsactie", kolom `entries.plain_addon`, orderregels `opening_offer` (negatief) en `plain_addon` |

| Ophalen bij aanmelden (Bennie, 1 nov) | Ophaalservice alleen in het portaal te kiezen en te betalen | In stap 4 heet het pakket "Deelname bij zelf aanleveren" en is er een aparte keuze "Indien ophalen: voorrijkosten + EUR 45"; die komen op de aanmeldorder. In het portaal kiest de bakker daarna alleen de vrijdag, zonder tweede betaling. Bennie vroeg ook het KvK-veld weg te halen; dat blijft staan (besluit Raphael 1 nov): optioneel, maar een ingevuld KvK-nummer dat al is aangemeld wordt geweigerd, tegen dubbele aanmeldingen | Kolom `entries.pickup_prepaid`, orderregel `pickup_fee`; `RequestPickup` activeert de aanvraag dan direct |

| Aanlevermoment na betaling (Raphael, 2 nov) | Moment kiezen alleen in het portaal, na inloggen; herinnering alleen de dag vóór het gekozen moment | Na de betaling kiest de bakker op de bedankpagina (`/aanmelden/status/{order}`) direct een aanlevermoment, of de ophaalvrijdag als hij ophalen al betaalde; zonder inloggen, de link is uniek per order. Wie na een dag nog niets koos, krijgt dagelijks om 09:30 een herinnering met die link, hoogstens drie. Na twee herinneringen staat er een taak "Nog geen aanlevermoment" in het dashboard | `PlanningOptions`, `deliveries:plan-reminder`, kolommen `entries.planning_reminders` en `planning_reminded_at`, WorkQueue |

| Huisadres bij aanmelden (Raphael, 2 nov) | Adres staat volledig op het openbare profiel | Stap 2 legt uit dat een huisadres mag (kraam of standplaats zonder postcode). Met het vinkje "Dit is mijn huisadres" toont het profiel alleen de plaats: geen straat, postcode, routelink of coördinaten | Kolom `locations.hide_address`; `site/deelnemer.blade.php` |

| Website en teller (Bennie, 3 nov) | Website alleen met https://; stap 2 toont "Nog X van 50 plekken beschikbaar" | "www.bakkerij.nl" of "bakkerij.nl" mag; de app zet er https:// voor (aanmelding, profiel, goed doel, sponsor). Geen teller meer in stap 2; alleen een melding als de provincie vol is | `App\Support\WebsiteUrl` |

| Feedback Gill, Martijn en Bennie (4 nov) | KvK met dubbelcheck; ophaalvrijdag en -adres pas na betaling; tellers ("nog X plekken", "7 bekendgemaakt · max. 600") bij klanten; backoffice zonder adres, e-mail, export of verwijderen | Geen KvK meer: dubbel is dezelfde bedrijfsnaam op dezelfde postcode in de editie (tweede kraam elders mag). Bij "ophalen" kiest de bakker in stap 4 direct de vrijdag en de ophaallocatie (adres, telefoon, toelichting zoals "bij de Hornbach"); na de betaling wordt de ophaalaanvraag automatisch vastgelegd. Nergens meer aantallen richting klanten, alleen "vol". Backoffice: contact, e-mail en adres bij de inschrijving, tabblad "Betaald", filter Betaling, export naar Excel/CSV en "Verwijderen" voor onbetaalde testaanmeldingen (beheerder en coördinatie). Voorrijkosten tonen "Betaald bij aanmelding" of "Betaald in portaal" in plaats van een rood kruisje | `entries.pickup_preference`, `RequestPreferredPickup`, `DeleteUnpaidEntry`, `EntryExport`, `LiveData` zonder `total`/`capacity` |

| Extra zichtbaarheid (6 nov) | Niet aanwezig | Per provincie 10 betaalde plekken, plek 1 EUR 950 tot plek 10 EUR 250 excl. btw (samen EUR 6.000). Elke plek gaat één keer weg; te kiezen bij het afrekenen en in het portaal, voor wie is aangemeld. Zichtbaar vanaf betaling tot en met 31 december, als "Uitgelicht in {provincie}" met het label "Betaalde vermelding": eigen blok op de provinciepagina, gescheiden van de Voorlijst, en bovenaan het deelnemersoverzicht | `entries`-los model `VisibilitySpot`, prijzen in `visibility_spot_prices_cents` (Editie), backoffice Geld > Zichtbaarheidsplekken. Bewust geen enkele koppeling met het rankingdomein; een test bewaakt dat |

| Conversietracking na betaling (Raphael, 9 nov) | Na de checkout terug op `/aanmelden/status/{order}`, dezelfde URL voor betaald, open en mislukt | Eigen bedankpagina `/aanmelden/bedankt/{order}`, alleen bereikbaar na een geslaagde betaling via de terugkeer-URL `/aanmelden/betaald/{order}`. Niet betaald: door naar de status. "Wordt verwerkt" ververst via de terugkeer-URL, zodat een late betaling ook op de bedankpagina eindigt. Herinneringsmails en het plannen van een aanlevermoment blijven op de status-URL, dus de bedankpagina telt alleen nieuwe betalingen (een verversing van de pagina telt wel opnieuw) | Routes `aanmelden.terug` en `aanmelden.bedankt`; GTM-trigger op paginapad begint met `/aanmelden/bedankt/` |

| Eén pakket, maximum 150 en plekken naar het portaal (Bennie, 9 en 10 nov) | Keuzes bij de aanmelding: pakket, kortingsactie, naturel erbij, zelf brengen of ophalen, zichtbaarheidsplek. 50 per provincie, 600 landelijk. Plekken EUR 950 tot EUR 250, zichtbaar vanaf betaling. Widget toont de zes nieuwste aanmeldingen en "28 aanmeldingen" bij de knop | Eén deelnamepakket (krenten, naturel en ophalen op vrijdag): normale prijs EUR 390 excl. btw, als introductieactie de helft, EUR 195 excl. btw (bevestigd door Raphael 10 nov); geen keuzes meer, ophalen is standaard. Landelijk maximaal 150 deelnemers, vol is vol. Zichtbaarheidsplekken uit de aanmelding, alleen in het portaal: introductie EUR 1.250, 950, 650, 550, 450 en vijf keer 250, met het reguliere tarief (EUR 2.250 tot EUR 650) ernaast; direct te betalen, maar pas zichtbaar vanaf de hoofdpublicatie, met een melding daarover boven de keuze. Wat al is aangemeld of verkocht blijft zoals het is. Bij de aanmelding staat dat er bij het ophalen gefilmd kan worden. De widget toont alle deelnemers en geen aantal meer; ook de kaart en de provinciepagina noemen geen aantallen | Editie-instellingen `bundle_cents`, `bundle_regular_cents`, `total_capacity`, `visibility_spot_regular_prices_cents`, `visibility_spots_start_at_publication`; tarief `EntryRate::Bundle`; `visibility_spots.starts_at`; `ProvinceCapacity::totalAvailable` |

**Aannames bij het ene pakket, door Bennie te bevestigen:** Het maximum van 150 geldt landelijk; per provincie blijft technisch 50 staan. "Na de bekendmaking" is de hoofdpublicatie van de editie; een nieuwe plek staat dus van 21 tot en met 31 december op de site. De naam van de plekken blijft "Uitgelicht" met "Betaalde vermelding" en wordt niet "Provinciale Top 10" zoals op zijn prijslijst. De voorrijkosten voor wie zich eerder aanmeldde en alsnog laat ophalen zijn niet aangepast. Voorwaarden artikel 3, 4, 4a, 5 en 14 zijn hierop herschreven en niet juridisch getoetst. Open: capaciteit per ophaalvrijdag nu iedereen laat ophalen, en de bannergenerator ("[Naam deelnemer] jullie oliebollen zijn goud waard") die wacht op het ontwerp zonder naam.

| Filmpje als betaalde extra (Gill, 10 nov) | Alleen de melding dat er bij het ophalen gefilmd kan worden | In stap 4 van de aanmelding, tussen het pakket en het ophaalblok, een vinkje "Filmpje": bij het ophalen wordt een kort filmpje van de kraam of bakkerij gemaakt. De prijs komt bij het pakket op dezelfde rekening. Zichtbaar in het portaal, bij de inschrijving, in de export en op de ophaallijst en ophaalroute, zodat de chauffeur weet waar hij moet filmen | Editie-instelling `video_addon_cents` (0 is uit), `entries.video_addon`, orderregel `video_addon` |

**Prijs en inhoud van het filmpje (Gill, 10 nov, 17:07):** EUR 350 excl. btw, normaal EUR 450 (`video_addon_cents` 35000, `video_addon_regular_cents` 45000, doorgestreept naast de prijs). De bakker krijgt het filmpje zelf en De Gouden Bol gebruikt het voor de sociale media; dat staat bij het vinkje, in de FAQ en in de voorwaarden (art. 4). Niet aangevinkt is geen filmpje en geen bedrag. Nog niet bekend: lengte en wanneer het wordt geleverd. Aangenomen: het filmpje hoort bij het ophalen (wie zelf brengt kan het niet kiezen), het telt mee voor de 10%-reservering en het is 21% btw. Wat de bakker precies krijgt (lengte, wanneer geleverd, eigen gebruik) staat nergens en moet Bennie of Gill aanleveren.

**Extra kraam op hetzelfde adres (melding Bennie, 24 nov):** kraamhouders vullen bij iedere kraam hun eigen (huis)adres in, waardoor een tweede kraam vastliep op "al aangemeld" (dezelfde bedrijfsnaam op dezelfde postcode). Dat blokkeert niet meer: stap 2 toont de melding met een vinkje "Ja, dit is een extra kraam of verkooppunt"; daarna gaat de aanmelding door als eigen bedrijf met eigen test en eigen betaling, en stap 3 vraagt om een eigen naam op de site. In het betaallinkformulier is het de schakelaar "Extra kraam". Aangenomen: iedere kraam betaalt het volledige tarief; een staffel voor meerdere kramen bestaat niet. De kramen van één e-mailadres staan samen in het portaal.

**Vereenvoudigde keuring (Gill, 27 nov):** Gill vond de keten (scannen, sessie plannen, schema, starten, zes logins, definitief per monster) te omslachtig; de jury is "voor nu" drie personen, wil op laptop of mobiel invoeren en heeft van de eerdere ophaaldagen notities. Gebouwd: (1) Ontvangst & registratie heeft een lijst "Verwacht" per ophaaldag met "Binnen" en "Alles binnen" (monster plus testnummer, zonder scannen); bij een eerdere dag gaat er geen ontvangstmail naar de bakker en testnummers terugzien is een gelogde kluisinzage. (2) Editie-instelling `auto_queue_samples`: een genummerd monster komt vanzelf in de lopende sessie "Keuring dd-mm-jjjj" voor alle actieve panelleden, met dezelfde uitsluitingen als het uitserveerschema. (3) Scorecontrole heeft "Scores invoeren": alle kaarten van een monster op één scherm, op testnummer en panelcode, met de datum van de keuring. Editie-instelling `paper_double_entry`: uit = één invoer volstaat. (4) Bulkactie "Definitief maken". Voor 2026 staan beide instellingen op de eenvoudige stand (migratie). Ongewijzigd: het panel ziet alleen testnummers, kaarten zijn na invoer onveranderlijk, alleen Scorecontrole voert in en maakt definitief, een panellid kan geen Ontvangst zijn. **Open, besluit Bennie:** het testreglement op de site zegt "minimaal zes panelleden" en "binnen 3 uur na aflevering getest"; met drie juryleden moet `min_valid_cards` naar 3 én het reglement worden aangepast. Dat is bewust niet automatisch gedaan. Ook open: wie de drie juryleden zijn (zij mogen niet de rol Ontvangst hebben) en of de notities van de eerdere dagen een score per onderdeel bevatten.

**Keuren vanaf de inschrijvingen (Bennie, 27 nov):** Bennie wil de cijfers invullen op het scherm Inschrijvingen, op de naam van de bakker, en het rapport daar direct kunnen printen of mailen. Gebouwd: drie kolommen naast de status (`EntryScoring`). "Keuren" verschijnt bij een genummerd monster en opent het venster van "Scores invoeren", met het vinkje "Uitslag direct definitief maken". "Pdf of printen" opent het rapportdocument; "Rapport mailen" is hetzelfde als Vrijgeven bij Persoonlijke rapporten. Ongewijzigd en bewust: de koppeling bakker–testnummer komt uit de kluis, dus "Keuren" is er alleen voor wie de kluis mag inzien (Ontvangst of Publicatie) én Scorecontrole is; iedere keer openen is een gelogde inzage (`scores invoeren bij inschrijving`), de lijst tonen niet. Een panellid krijgt de knop dus nooit, en een beheerder zonder Ontvangst ook niet. Bennie heeft op 27 nov het minimum aantal kaarten op live zelf op 1 gezet en is zelf het enige panellid (P01). **Open, besluit Bennie:** (1) wie op naam keurt, ziet de bakker; de site, het certificaat en het rapport zeggen "blind beoordeeld". Wil Bennie zelf op naam invoeren, dan moet P01 een eigen jury-account worden en krijgt Bennie Ontvangst en Scorecontrole. (2) Het testreglement zegt nog "minimaal zes panelleden" en het rapport toont het aantal kaarten.

**Scherm Keuring (Bennie, 27 nov):** Bennie vond de keten over meerdere schermen en rollen te ingewikkeld en liet zijn eigen rapportgenerator zien: links de deelnemers met hun cijfer, rechts per deelnemer de tabbladen Beoordelen, Rapport, Certificaat en E-mail. Gebouwd als één pagina `Judging` (menu "Keuring", `/admin/keuring`) die de bestaande stappen achter elkaar uitvoert: binnenmelden (monster, testnummer, klaarzetten voor de jury, zonder ontvangstmail), kaarten invoeren en definitief maken in één knop, rapport en certificaat ingesloten met print/pdf, en "Rapport mailen" (= vrijgeven). "Blind keuren (namen verbergen)" staat standaard aan; het ingesloten rapport toont dan ook geen naam (`?ingesloten=1`). Afwijkingen van zijn generator, bewust: scores zijn hele punten per jurylid (geen decimalen), er is geen opmerking per onderdeel, een opgeslagen cijfer ligt vast (correctie via Scorecontrole), en er is geen gecombineerde pdf van rapport en certificaat. **Niet gebouwd:** de beheerder toegang geven tot de kluis. Het scherm is er alleen voor wie de kluis mag inzien (Ontvangst of Publicatie) én Scorecontrole is; op live is dat op 27 nov alleen Gill. Bennie is zelf panellid P01 en kan het scherm daardoor niet openen. **Open, besluit Bennie:** wie keurt er met dit scherm. Wil Bennie het zelf, dan wordt P01 een eigen jury-account en krijgt hij Ontvangst en Scorecontrole; hij ziet dan bij het invullen welke bakker het is (namen staan standaard uit), terwijl de site "blind beoordeeld" belooft.

**Keuring: concept dat vanzelf bewaart (Gill en Raphael, 27 nov):** Raphael zette een losse rapportgenerator neer waarin alles open blijft en vanzelf opslaat; Gill vroeg of dat in het systeem kan, met aanpassen en wissen per klant en het rapport in het portaal. Het scherm Keuring werkt nu zo: wat wordt ingetypt is een concept (`judging_drafts`, per inschrijving en jurycode, zonder testnummer; de koppeling blijft in de kluis) dat bij het verlaten van een veld wordt bewaard. Aanpassen en "Invoer wissen" kan tot "Definitief maken"; pas dan ontstaan de scorekaarten, en die blijven onveranderlijk. Het tabblad Rapport toont vooraf een conceptrapport (`documenten.rapport-concept`); het tabblad E-mail heeft "Definitief maken en mailen" in één knop. Nieuw is een optionele opmerking per onderdeel (`confidential_reports.criterion_remarks`), als extra kolom op het rapport. Na definitief blijven de teksten op het rapport aan te passen, de cijfers niet. De zin "Gemiddelde van N geldige scorekaarten" staat alleen nog op het rapport bij meer dan één kaart. Open: een cijfer wijzigen na "Definitief maken" en vóór de landelijke publicatie heeft geen route (scorecorrectie weigert een definitieve uitslag, het correctiedossier vraagt een gepubliceerde uitslag en de rol Publicatie); een bakker handmatig toevoegen kan niet op dit scherm.

**Naturel-test: tweede keuring en tweede rapport (Gill, 27 nov):** Gill zag in de mail "Product: Oliebol met krenten en rozijnen" en vroeg om een rapport voor de naturel. De testketen was daar niet op ingericht (zie "Open bij de naturel-test" hieronder); op live hadden toen 39 van de 53 bevestigde deelnemers de naturel-test. Gebouwd als extra ronde `SampleRound::Plain`: een tweede monster van dezelfde bakker met een eigen testnummer (N001), eigen scorekaarten en een eigen uitslag, via dezelfde keten en dezelfde regels (kluis, onveranderlijke kaarten). Het scherm Keuring toont bij een bakker met `plain_addon` de keuze "Krentenbol / Naturel". Rapport en concept horen nu bij inschrijving plus ronde (`confidential_reports.round`, `judging_drafts.round`); het naturel-rapport bewaart zijn uitslag zelf (`result_snapshot`). Het portaal toont beide rapporten en de mail noemt het product. **Aanname, door Bennie te bevestigen:** de naturel telt niet mee voor de provinciale of landelijke ranglijst en krijgt geen eigen ranglijst; er komt geen publicatie-item en de status van de inschrijving volgt alleen de krentenbol. Wil Bennie wel een naturel-ranglijst, dan is dat een aparte uitbreiding. Niet gedaan: naturel ontvangen via Ontvangst & registratie met een eigen knop (kan daar wel via de rondekeuze), en het certificaat noemt geen product.

**Like-en-deelactie voor een bakker buiten de Top 10 (Gill, 1 dec):** twee deelnemers wilden meedoen met de like-en-deelactie en Gill vroeg om QR-codes. De cadeaubonnenactie bestond alleen als automatische actie voor de Top 10 na de bevriezing. Nieuw: knop "Actie starten voor een bakker" bij Campagne > Cadeaubonnen (beheerder en Bonbeheer), met `StartVoucherCampaign`. De actie krijgt `voucher_campaigns.origin = opt_in` en werkt verder hetzelfde (winnaars in het portaal, claimlink, bon met QR-code, scanner). Omdat de ranglijst geheim is tot de publicatie en deze bakkers niet in een Top 10 hoeven te staan, noemen de startmail, de claimmail en de claimpagina de Top 10 alleen nog bij `origin = top10`. **Aannames, door Bennie te bevestigen:** standaard het aantal bonnen en de waarde van de editie (10 bonnen van EUR 45, aan te passen per actie) en dezelfde einddatums als de Top 10-actie; de bakker betaalt de bonnen zelf; bij te weinig winnaars op de deadline legt het systeem net als bij de Top 10 een tekort vast (doorfactureren blijft handwerk). **Open:** de actievoorwaarden op de site zeggen dat de actie "rondom de definitieve provinciale Top 10" plaatsvindt en loopt van 21 tot en met 28 december; een actie die eerder start of van een bakker buiten de Top 10 is, valt daar naar de letter niet onder. De tekst is juridisch getoetst en hier niet aangepast.

**Filmpje uitgezet (Gill, 24 nov):** op live staat `video_addon_cents` op 0; het vinkje is weg uit de aanmelding, de FAQ en het betaallinkformulier. De melding dat er bij het ophalen gefilmd kan worden staat daardoor weer in stap 4 en in de FAQ. Betaalde bestellingen houden hun filmpje. Terugzetten: 35000 invullen bij Instellingen > Editie. Open: of de melding ook weg moet, en of Bennie het filmpje nog via een betaallink wil verkopen (dan is een aparte schakelaar nodig). Artikel 4 van de voorwaarden noemt het filmpje nog als extra.

| Meekijken in het portaal van een bakker (Gill, 10 nov) | Niet mogelijk; de handleiding zei "dat kan niet en hoort niet" | Knop "Portaal bekijken" in het bakkerdossier, bij een inschrijving en bij een account. De medewerker ziet het portaal zoals de bakker het ziet, met een balk "Je kijkt mee" en "Stop meekijken". Alleen lezen: elk schrijfverzoek wordt geweigerd. Rapport, uitslag en oorkonde blijven dicht. Stopt vanzelf na 60 minuten, of zodra de medewerker uitlogt of zijn rol kwijt is. Elke start komt in de auditlog (`portal.viewing_started`, medewerker, bedrijf, account). De bakker merkt niets: geen laatste login, geen onthoud-mij-token, eigen sessies blijven geldig | `PortalViewing` (service), `RestrictPortalViewing` (middleware op de portaalroutes), `ViewPortalAction` (Filament) |

**Aannames bij het meekijken:** alleen de rollen beheerder, ontvangst en financiën mogen het (zij kennen de deelnemer al bij naam; communicatie, testcoördinatie, scorecontrole, panel, publicatie en bonbeheer niet). Meekijken is kijken: wijzigen namens de bakker gebeurt in de backoffice. Rapport en uitslag zijn bewust dicht, zodat de koppeling tussen een deelnemer en zijn scores niet via deze weg zichtbaar wordt vóór de publicatie.

| Feedback 10 en 11 nov (Gill, Bennie) | Portaal alleen te vinden via de mail; "Ander moment kiezen" als tweede knop bovenaan het dashboard; "Uitgelicht (betaalde vermelding)" op de deelnemerskaarten; Top 10 partner alleen op de sponsorpagina | Inlogknop "Inloggen" in de header van de publiekssite (naast de aanmeldknop, in het mobiele menu) en een link in de footer. "Ander moment kiezen" is de eerste tegel bij "Ook handig"; de andere tegels zijn opgeschoven (links: moment, profiel, aanleverbewijs; rechts: factuur, oorkonde, collega). Op de deelnemerskaarten staat alleen nog "Uitgelicht"; de uitleg staat één keer onder de lijst. Het sponsorpakket "Top 10 partner" staat ook in het portaal (Aanmelding en betaling, en Sponsoren) met een knop naar het aanvraagformulier | `EntryJourney::sideActions()`, `site/partials/header`, `site/partials/deelnemers-grid`, `portal/partials/top10-partner` |

| Aanmelding met betaallink (Bennie, 12 nov) | De organisatie kon een bakker alleen aanmelden via de aanmeldpagina op de site | In de backoffice bij Inschrijvingen de knop "Aanmelding met betaallink": gegevens van de bakker, wat hij afneemt (pakket, filmpje, uitgelichte plek) en hoe lang de link geldig is. Het resultaat is een gewone aanmelding met een langere reservering; de link is de bestaande statuspagina. De bakker ziet daar het overzicht met bedragen, gaat zelf akkoord met de deelnamevoorwaarden en de privacyverklaring en betaalt. De link is terug te vinden bij de inschrijving ("Betaallink") | `PaymentLinkActions` (Filament), `RegistrationData::termsAccepted` en `::reservationMinutes`, `AcceptTermsForEntry`, `RegistrationStatusController::retry` |

**Aannames bij de betaallink:** het akkoord op de voorwaarden kan de organisatie niet namens de bakker geven; daarom zijn de twee vinkjes op de betaalpagina verplicht en wordt het akkoord pas dan vastgelegd (met tijdstip en IP-adres, in de auditlog als `entry.terms_accepted`). Standaard is de link 14 dagen geldig, maximaal 60; zo lang telt de plek mee voor het maximum en blijft een gekozen uitgelichte plek bezet. Alleen beheerder, ontvangst en financiën maken een link. De bakker krijgt niet automatisch een e-mail met de link: de organisatie deelt hem zelf. De link is er voor een nieuwe aanmelding; een losse betaling voor een bakker die al is aangemeld (alleen een filmpje of plek erbij) en sponsorpakketten vallen er niet onder.

| Partnerpakket bij de betaallink (Bennie, 12 nov) | Bij "Aanmelding met betaallink" alleen deelname, filmpje en uitgelichte plek; Top 10 partner alleen als sponsoraanvraag zonder directe betaling | In het formulier van de betaallink een keuze "Partnerpakket" met drie pakketten (EUR 450, EUR 350, EUR 250 excl. btw). Het gekozen pakket is een eigen orderregel, zodat de bakker deelname en pakket in één keer afrekent. Zichtbaar op de betaalpagina, op de factuur, in het portaal, bij de inschrijving en in de export | Editie-instelling `partner_packages` (naam en prijs, leeg is uit), `entries.partner_package`, orderregel `partner_package` |

**Open bij het partnerpakket:** alleen de naam van het eerste pakket is genoemd ("top partner"); "Partner B" en "Partner C" zijn werknamen die op de factuur komen tot Bennie de echte namen geeft. Wat een bakker voor elk pakket krijgt is niet aangeleverd, dus de site doet er nog niets mee: het is nu alleen een betaalde regel die de organisatie zelf opvolgt. Het staat los van het sponsorproduct "Top 10 partner" (zelfde bedrag, maar dat is een sponsor die pas na de uitslag betaalt). Een partnerpakket mag nooit een plaats in de uitslag suggereren en heeft geen invloed op de test.

| Bericht bij een ophaalvrijdag (Gill, 19 nov) | De notitie bij een ophaalvrijdag was alleen in de backoffice te zien | De notitie is een bericht voor de bakker. Het staat bij het kiezen van de vrijdag (aanmelding, betaalpagina na betaling, portaal), bij de gekozen vrijdag op de statuspagina en in het portaal, en in de bevestigingsmail van de ophaalservice. In de backoffice heet het veld "Bericht voor de bakker" | `pickup_days.notes`, `PickupDayResource`, `PickupConfirmedNotification` |

**Aanname bij het bericht:** het veld is vanaf nu openbaar voor bakkers en dus niet meer geschikt voor interne aantekeningen. Op 19 november stond er op live één notitie, die van Gill bij 11 december ("Datum ophalen wordt naderhand bepaald"); er zijn dus geen interne notities zichtbaar geworden.

| Certificaat, rapport en persbericht naar de sjablonen (Raphael, 24 nov) | Oorkonde en rapport in een eigen, donkere opmaak en alleen voor de bakker in het portaal; persberichten alleen als webpagina | Eén documentopmaak naar de drie aangeleverde pdf's (roomkleurig vel, gouden kader). De organisatie maakt ze vanuit de backoffice: "Certificaat" bij een inschrijving of voor een selectie, "Pdf" bij een persoonlijk rapport of voor een selectie, "Pdf" bij een persbericht. Het portaal toont certificaat en rapport in dezelfde opmaak; een gepubliceerd persbericht heeft op de site "Download als pdf". De pdf ontstaat via het afdrukvenster van de browser | `x-document`, `documents/*`, `Admin\DocumentController`, `PressReleaseDocument`, `press_releases.subtitle/quote/quote_name/quote_role`, editie-instelling `certificate_signatory` |

**Aannames bij de documenten:** de naam "oorkonde" is "certificaat van deelname" geworden (de route heet nog zo). Op het rapport staat volgens het sjabloon geen naam maar het deelnemersnummer (de deelnemercode). De kolom "Opmerking" per onderdeel uit het sjabloon ontbreekt, omdat het panel geen opmerking per onderdeel vastlegt; "Wat al goud is" en "Op weg naar goud" zijn de sterke punten en verbeterpunten uit het rapport. Wie een onderdeel in de backoffice mag zien, mag er het document van maken; het uitdraaien van rapporten komt in de auditlog (`report.documents_generated`). Gouden tekst is ook hier `#8A5A00`, waar het sjabloon in de grote koppen het lichtere goud gebruikt. Een citaat, een subkop en de naam namens de jury worden nooit verzonnen: leeg is leeg. Geen pdf-pakket op de server: de browser maakt de pdf.

**Aannames bij deze feedback:** de woorden "betaalde vermelding" zijn van de kaarten en uit de kop op de provinciepagina, maar de uitleg dat deze deelnemers voor extra zichtbaarheid hebben gekozen en dat dit los staat van de test blijft staan, zodat een betaalde plek voor bezoekers herkenbaar is. De Top 10 partner in het portaal is een aanvraag zonder betaalverplichting, net als op de sponsorpagina; of een deelnemer zelf partner mag zijn bij een Top 10-vermelding beslist de organisatie bij de aanvraag. De naam op de site wijzigt de organisatie in de backoffice (inschrijving, "Naam op de site"); de bakker kan dat niet zelf.

**Aannames bij extra zichtbaarheid, door Bennie te bevestigen:** de pdf noemt dit "provinciale Top 10", maar op de site heet het "Uitgelicht" omdat Top 10 de naam van de testuitslag is en betaalde plekken daar niet op mogen lijken. Aangemeld zijn is genoeg; de naturel-test is geen voorwaarde. Een plek telt mee voor de 10%-reservering. Geen terugbetaling na betaling, behalve bij annulering door de organisatie (voorwaarden artikel 4a, nieuw en niet juridisch getoetst).

**Open bij de naturel-test:** de extra test is verkocht en staat zichtbaar bij de inschrijving, in het portaal en bij ontvangst. De testketen zelf (aantal stuks, eigen testnummer, scorekaarten, rapport en of de naturel een eigen ranglijst krijgt) is nog niet ingericht. Bennie moet dit vóór de eerste naturel-levering beslissen. **Bijgewerkt 27 nov:** de keuring en het rapport zijn gebouwd (zie "Naturel-test: tweede keuring en tweede rapport"); open blijft alleen of de naturel een eigen ranglijst krijgt.

**Eigen aannames bij de briefing (corrigeerbaar):**

- EUR 150, EUR 75 en EUR 45 zijn **exclusief btw**, net als de sponsorprijzen. Open beslispunt; omzetten is een prijswijziging in de backoffice.
- Publieksnaam in mails en rapport is **De Gouden Bol** (briefing §2). Het aangeleverde mail- en rapportsjabloon zeggen "De Gouden Oliebol"; omzetten kan met `MAIL_BRAND_ACCENT=Oliebol` en `APP_NAME`.
- **Btw-nummer**: geen van de twee aangeleverde nummers wordt gebruikt; facturen tonen "[BTW-NUMMER WORDT BEVESTIGD]" tot `INVOICE_ISSUER_VAT` is gezet.
- Kortingsactie: de bakker kiest bij het aanmelden de actieprijs, levert de link (of een schermafbeelding) aan in het portaal, en betaalt pas na goedkeuring. De plek blijft 7 dagen vast. Afgewezen: opnieuw aanleveren of de standaardprijs betalen.
- Ophaalservice: één ophaalaanvraag per inschrijving; wijzigen tot 24 uur vooraf; terugbetalen bij annuleren gaat via de boekhouding. Na betaling van de ophaalservice kan de bakker niet zelf terug naar zelf brengen.
- Sponsoren hebben geen account maar een persoonlijke beheerlink (30 dagen geldig, opnieuw aan te vragen op `/sponsoring/beheer`).
- Vaste sponsorpakketten worden na betaling eerst gecontroleerd door de organisatie ("gecontroleerd zichtbaar"); pas daarna staan ze online. Zichtbaarheid loopt tot 31 december van het editiejaar.
- Top 10 partner is altijd een reservering zonder betaling; de koppeling met een deelnemer en de betaling volgen na de officiële uitslag. Top 10-vermeldingen ("Bakt met") verschijnen nooit vóór de hoofdpublicatie.
- Een korting of ophaalservice telt mee voor de 10%-reservering (de regels hebben `counts_for_charity`); de kortingsregel is negatief, zodat de grondslag het werkelijk betaalde bedrag is.

**Open beslispunten uit de briefing (§14), nog niet beslist:**

| Beslispunt | Werkaanname |
|---|---|
| Juiste btw-nummer en juridische factuurentiteit | Nederlands Test Instituut, btw-nummer volgt |
| EUR 150 en EUR 45 inclusief of exclusief btw | Exclusief |
| Precieze voorwaarden kortingsactie, bewijs en moment van goedkeuring | Link of schermafbeelding; handmatige goedkeuring; 7 dagen plek vast |
| Ophaalvrijdagen, capaciteit, routeplanning, wijzigingstermijnen | Vrijdagen en capaciteit in de backoffice; 24 uur; CSV-export voor een externe routeplanner |
| Aanleverperiode "1 november t/m 4 januari" botst met 21 december | De app gebruikt de datums van de editie (eerste en laatste testdag) |
| Publicatie landelijke ranglijst 21 december 2026 12:00 definitief? | Ja, als datum in de editie; de aftelling op site en portaal leest die datum |
| Grondslag 10% goede doelen | Ongewijzigd: besluit 8 (ontvangen bedragen excl. btw) |

**Inhoud die nog botst met de briefing.** De pagina's uit de site-export (home, test, provincies, pers) spreken nog van een "Voorlijst" vanaf 1 november met tussenstanden. Met de geheime ranglijst tonen de provinciepagina's tot 21 december geen cijfers. De FAQ en de deelnamevoorwaarden zijn aangepast; de overige teksten moet Bennie in de CMS-export bijwerken, of de instelling "Ranglijst geheim tot de hoofdpublicatie" uitzetten.

**Voorwaarden en privacy zonder invulplekken (verzoek Raphael 30 okt 2026).** Alle gele invulplekken, conceptmeldingen en "nog te beslissen"-blokken op `/voorwaarden`, `/voorwaarden/*` en `/privacy` zijn vervangen door definitieve tekst (versie 30 oktober 2026), met de app en de briefing als bron. Waar nog geen besluit lag, is dit gekozen; Bennie (en bij voorkeur een jurist) moet dit bevestigen:

- Contact voor privacy en klachten: info@degoudenoliebol.nl. Bevoegde rechter: Rechtbank Gelderland. Rechtsvorm van Nederlands Test Instituut weggelaten.
- Bewaartermijnen: aanmelding 2 jaar na de editie; uitslagen en scoreregister blijvend; cadeaubonwinnaars tot 31 maart, daarna geanonimiseerd; contact 1 jaar; sponsors 2 jaar (facturen 7 jaar); panelleden 2 jaar, daarna gepseudonimiseerd (doc 05).
- Annuleren door de deelnemer: geen terugbetaling na betaling. Annuleren door de organisatie: volledige terugbetaling. Aansprakelijkheid beperkt tot het betaalde bedrag (niet bij opzet of bewuste roekeloosheid). Wijzigingen van de voorwaarden 14 dagen vooraf aangekondigd.
- Klachten: bezwaar tegen een uitslag via het portaal binnen 3 werkdagen; overige meldingen binnen 14 dagen; ontvangstbevestiging binnen 2 werkdagen; beslissing binnen 3 werkdagen door twee medewerkers buiten panel en registratie.
- Cadeaubonnen: 21 t/m 28 december 2026; 18+ en in Nederland; ondernemer kiest de winnaars; foto en delen bij verzilvering zijn vrijwillig (de bon blijft geldig); de bonwaarde komt voor rekening van de ondernemer.
- Merkgebruik: landelijke erkenning heet "Landelijke lijst" (Top 10, zoals in de app); geldigheid volgens doc 04 §6.
- Privacy noemt Mailgun, Stripe, Google Analytics (alleen na toestemming via de cookiebalk) en Google Tag Manager. Let op: Tag Manager laadt zonder toestemming; tags die cookies plaatsen moeten in GTM op toestemming wachten.
- Deze pagina's komen uit de site-export: een nieuwe `tools/site-import.mjs` overschrijft ze. De teksten in de backoffice (`TermsVersion`, akkoord in de wizard) zijn nog niet gelijkgetrokken.

## 4. Aanvullende eigen aannames (niet in de briefing; corrigeerbaar)

| Onderwerp | Aanname |
|---|---|
| Taal in code | Engels in code/tabellen, Nederlands in UI/routes/docs (doc 03) |
| Database | MySQL 8 met drie databases en drie gebruikers (doc 03); PostgreSQL blijft mogelijk |
| Auth deelnemers | Eigen Laravel-auth met magic link + wachtwoord; medewerkers via Filament-login met verplichte 2FA |
| Rollen | `spatie/laravel-permission` met rollen uit doc 03 en editie-scoped verbodscheck |
| Publieke id's | ULID's; slugs voor bedrijven en provincies |
| Cijfernotatie | Komma in de UI ("9,4"), punt in data |
| Afronding | Half-up op één decimaal (PHP `round($x, 1)`) |
| Cadeaubon-code | `GB{jj}-{3 letters}-{4 alfanumeriek}` zonder verwarrende tekens (geen 0/O, 1/I/L) |
| Panel-API | Sanctum-tokens per panellid per sessie; korte levensduur |
| Backoffice-navigatie | Op werk in plaats van op de tien domeinen: Bakkers, Testdagen, Uitslag, Campagne, Geld, met Instellingen in de voet van de sidebar; menunamen als taakwoorden; dashboard met seizoensbalk en "Jouw werk vandaag" per rol. Akkoord Raphael 25 sep 2026 na de UX-review (docs/02 §7). |
| Dark mode | Niet voor site/portaal/backoffice in 2026 |
| Knoptekst | Espresso op goud (contrast) i.p.v. room op goud uit het concept. Uitzondering (besluit Raphael 30 okt 2026): de aanmeldknop in de navigatie heeft crème tekst, gelijk aan de website. Let op: crème op goud haalt het WCAG-contrast voor kleine tekst niet |
| Aanspreekvorm | "u/uw" richting bakkers (zoals concepten); neutraal richting consument |
| Rolverbod | Tot release 2 globaal per gebruiker (panellid ≠ intake/publicatie); editie-scoping volgt zodra de panelpool per editie bestaat |
| Tijdopslag | UTC in de database, `Europe/Amsterdam` bij weergave (`App\Support\DutchTime`, `FilamentTimezone`) |
| Filament | Versie 5.8 met ingebouwde TOTP-MFA (verplicht voor alle medewerkers), geen aparte passkey-koppeling in 2026 |
| Pakketprijs | Briefing 29 okt: EUR 150 excl. btw, actieprijs EUR 75 na goedgekeurde kortingsactie (zie §3a); aanpasbaar in de backoffice |
| Betalingen | **Besluit Raphael 29 okt 2026: Stripe in plaats van Mollie.** Lokaal een nep-checkout (`PAYMENT_DRIVER=fake`); acceptatie en productie Stripe Checkout (`PAYMENT_DRIVER=stripe`) met webhook `/webhooks/stripe`; de Mollie-koppeling blijft als alternatief in de code. Bankoverschrijving kan Financiën handmatig als betaald markeren |
| Deelnemersaccounts | Eigen tabel en guard (`participant`), nooit toegang tot de backoffice; e-mailadres is de sleutel, één account kan meerdere bedrijven hebben |
| Reservering | Een onbetaalde aanmelding houdt 60 minuten een plek vast (`RESERVATION_MINUTES`); daarna vervalt de plek automatisch |
| Factuur | Doorlopend per jaar (`2026-0001`); afzender Nederlands Test Instituut (briefing 29 okt), btw-nummer volgt |
| Publiek vóór publicatie | Bevestigde deelnemers staan met naam, plaats en goedgekeurde tekst op de site als "Deelnemer 2026", zonder cijfer |

## 5. Ontbrekende input (blokkerend voor specifieke onderdelen)

| Ontbreekt | Blokkeert | Tijdelijke oplossing |
|---|---|---|
| Exacte 8 onderdelen + puntverdeling + toelichting | Panel-app, scoreblok, "hoe werkt de test" | Placeholder-model in seeder (doc 03) |
| Pakketinhoud en rechtenmatrix | Aanmeldstap "pakket", portaal-marketingrechten | Generieke catalogus met dummy-pakketten |
| Criteria goede doelen | Beoordelingschecklist | Vrije checklist, later vullen |
| Logobestanden en beeld | Alles visueel | SVG-werklogo uit concepten; placeholders zonder Unsplash |
| Teksten publiekssite, voorwaarden, privacy, actievoorwaarden | Release 1 QA-gate | Lorem-vrije placeholders met duidelijke `[TEKST VOLGT]`-markering |
| Boekhoudpakket | Facturatiekoppeling | Interface `AccountingGateway` met `NullDriver`; Moneybird en Exact als drivers |
| Pizzaplatform-code | Hergebruik | Zelf bouwen, inwisselbaar houden |
| Testlocatie(s), labelprinter-type | Etiketten, slots | Generieke browser-print op 62 mm labels |

## 6. Risico's die ik in de gaten houd

- **Tijd**: 19 dagen tot release 1. Prioriteit ligt bij aanmelden + betalen + portaalbasis + backoffice-rollen.
- **Rangberekening**: fout hier is fataal; engine eerst, met tests, vóór UI.
- **Cadeaubonnen**: zeven dagen venster; atomaire verzilvering en offline-gedrag van de scan-app testen met echte telefoons.
- **Contrast**: gouden tekst op licht faalt AA; consequent `goud-tekst` gebruiken.
- **Embargo**: assets alleen via ondertekende URL's; geen publieke storage-paden vóór 21 december.
- **Cache-invalidatie**: publicatie moet precies de geraakte pagina's verversen; test met tags.
