# Tietoturva

Tämä dokumentti kokoaa Rytkösten sukuseuran sivuston tietoturvakovennukset: mitä on toteutettu teemakoodissa ja mitkä asiat hoidetaan palvelin- ja ylläpitotasolla. Liittyy tikettiin #336.

Sivustolla käsitellään henkilötietoja (tapahtumailmoittautumiset, jäsenyydet, WooCommerce-tilaukset), joten tietoturva ja [tietosuoja](tietosuoja.md) kulkevat käsi kädessä.

## Mitä kuuluu mihinkin

Repossa on versioituna vain `wp-content/`. WordPress-core, liitännäiset, palvelimen `.htaccess` ja palvelinkonfiguraatio ovat repon ulkopuolella. Siksi tietoturva jakautuu kahteen osaan:

- **Teemakoodi** (`inc/security.php`) — alla "Toteutetut kovennukset".
- **Käyttöönotto / CI** (`.github/workflows/`) — alla "Käyttöönoton tietoturva (GitHub Actions)".
- **Palvelin / ylläpito** — alla "Palvelintason checklist". Näitä ei voi toteuttaa teemassa.

## Toteutetut kovennukset (teemakoodi)

Kaikki alla oleva on moduulissa [`inc/security.php`](../wp-content/themes/rytkoset-theme/inc/security.php). Koko kovennuspaketin voi poistaa käytöstä suodattimella `rytkoset_theme_enable_security_hardening`.

### Käyttäjien luetteloinnin esto

Estää bottiverkkoja keräämästä kirjautumisnimiä brute-force-hyökkäyksiä varten:

- **REST API:** `/wp/v2/users` ja `/wp/v2/users/<id>` poistetaan kirjautumattomilta (`rest_endpoints`-suodatin). Kirjautuneet käyttäjät säilyttävät pääsyn, joten wp-admin ja blokkieditorin tekijävalinta toimivat normaalisti.
- **`?author=N`:** numerokysely ohjataan etusivulle (301) ennen kuin WordPress paljastaa kirjautumisnimen `/author/<slug>/`-osoitteena. `/author/<slug>/`-arkistot säilyvät ennallaan.
- **Käyttäjäsitemap:** coren `/wp-sitemap-users-1.xml` poistetaan (`wp_sitemaps_add_provider`-suodatin). WordPress 5.5+ listaa siinä kaikki julkaisseet tekijät ja paljastaa heidän `/author/<nicename>/`-arkistonsa. Muut sitemapit (postit, sivut, taksonomiat) säilyvät.
- **Kirjautumisvirheet:** `wp-login.php` näyttää saman virheen tuntemattomasta käyttäjänimestä, tuntemattomasta sähköpostista ja väärästä salasanasta (`wp_login_errors`-suodatin). Tyhjien kenttien, evästeiden, lisäosien ja salasanan palautuksen viestit säilyvät ennallaan.

### XML-RPC estetty

`xmlrpc.php` on yleinen brute-force- ja DDoS-vahvistuskohde, eikä sivusto käytä sitä (ei Jetpackia, mobiilisovellusta eikä pingbackejä):

- `xmlrpc_enabled` palautetaan epätodeksi → kaikki todennusta vaativat metodit (mm. `system.multicall`) estetään.
- `pingback.ping`-metodit poistetaan → sivustoa ei voi käyttää DDoS-heijastimena.
- `X-Pingback`-otsake riisutaan vastauksista.

Erikseen kytkettävissä suodattimella `rytkoset_theme_disable_xmlrpc`.

### Selaintason tietoturvaotsakkeet

Lähetetään etusivun pyynnöille (`send_headers`); wp-admin ohitetaan. Muokattavissa suodattimella `rytkoset_theme_security_headers`.

| Otsake                   | Arvo                                       | Suoja                                   |
| ------------------------ | ------------------------------------------ | --------------------------------------- |
| `X-Content-Type-Options` | `nosniff`                                  | Estää MIME-tyypin arvauksen             |
| `X-Frame-Options`        | `SAMEORIGIN`                               | Clickjacking-suoja                      |
| `Referrer-Policy`        | `strict-origin-when-cross-origin`          | Rajoittaa referrer-tiedon vuotamista    |
| `Permissions-Policy`     | `geolocation=(), microphone=(), camera=()` | Estää käyttämättömät selainominaisuudet |

> **HSTS** (`Strict-Transport-Security`) ja **Content-Security-Policy** on jätetty tarkoituksella pois teemasta. HSTS kuuluu HTTPS-/palvelintasolle, ja tiukka CSP rikkoisi helposti wp-adminin, WooCommercen ja kolmansien osapuolten maksukomponentit. Nämä hoidetaan palvelintasolla, ks. alla.

### Roskarekisteröitymisten esto

Sivustolla on avoin WordPress-rekisteröityminen (*Asetukset → Yleiset → Jäsenyys*). Roskabotit (esim. uhkapelidomainit, nimi+satunnaisnumero -tunnukset) löytävät rekisteröitymislomakkeen automaattisesti. Kevyt suoja ilman kolmannen osapuolen liitännäisiä:

- **Honeypot-kenttä:** rekisteröitymislomakkeeseen (`register_form`) lisätään piilotettu tekstikenttä, jota ihminen ei näe (pois ruudulta, `aria-hidden`, `tabindex="-1"`). Lomakkeet automaattisesti täyttävät botit kirjoittavat siihen ja paljastuvat; rekisteröityminen hylätään `registration_errors`-suodattimessa.
- **Estetyt sähköpostidomainit:** rekisteröityminen tunnetuilla uhkapeli-TLD:illä (`.casino`, `.bet`, `.poker`) estetään. Listaa voi laajentaa suodattimella `rytkoset_theme_blocked_registration_email_patterns` (vertailu domainin loppuosaan).

Tuotannossa havaittiin 23.7.2026 aktiivinen bottiaalto, joka ohitti honeypotin ja domain-estot. Rekisteröintiä ei voida sulkea sukujuhlien alla, joten suojauksen toisena kerroksena käytetään **Simple CAPTCHA with Cloudflare Turnstile** -lisäosaa. Lisäosa suorittaa selainhaasteen ja varmentaa kertakäyttöisen tunnisteen palvelimelta Cloudflaren Siteverify-rajapinnassa ennen kuin WordPress hyväksyy käyttäjän.

#### Turnstilen tavoiteasetukset ja käyttöönottotarkistus

| Asetus | Arvo |
| --- | --- |
| Cloudflare-widget | Managed, hostname `rytkoset.net` |
| Pre-clearance | Pois käytöstä |
| Theme | Auto |
| Language | Auto Detect |
| Disable Submit Button | Käytössä |
| Advanced → Widget Size | Flexible (100 %) |
| Advanced → Appearance Mode | Always |
| Default WordPress Forms | Vain WordPress Register |
| WooCommerce Forms / bbPress / muut integraatiot | Pois käytöstä |
| Whitelist | Tyhjä, ellei ylläpidon testaukselle ole dokumentoitua tarvetta |
| Failsafe | Pois käytöstä; varmennus epäonnistuu suljetusti |
| Debug logging | Pois käytöstä |

> **Tuotannon avoin tarkistus 23.7.2026 klo 19.09:** Turnstile renderöityi rekisteröintilomakkeessa, lähetyspainike oli lukittu ennen varmennusta eikä widgettiä ollut kirjautumisessa tai salasanan palautuksessa. Widgetin julkiset asetukset olivat Theme `auto`, Appearance `always` ja Size `normal`; Size pitää vaihtaa tavoitteen mukaiseen arvoon **Flexible (100 %)** ennen lopullista mobiilisavutestiä. Testissä ei havaittu `cf_clearance`-evästettä. Managed-tila, hostname `rytkoset.net` ja pre-clearance pois varmistetaan lisäksi Cloudflare-hallinnasta, koska niitä ei voi luotettavasti päätellä julkisesta HTML:stä.

`assets/css/login.css` sovittaa `.cf-turnstile`-kääreen rekisteröintilomakkeen leveyteen ja ohittaa lisäosan `wp-login.php`:lle lisäämän negatiivisen inline-marginaalin. Cloudflaren Flexible-widgetin [dokumentoitu minimileveys on 300 px](https://developers.cloudflare.com/turnstile/get-started/client-side-rendering/widget-configurations/#widget-sizes), joten kapeimmassa tuetussa 320 px näkymässä widget keskitetään koko rekisteröintikortin levyiseksi. Lisäosan omia tiedostoja ei muokata. Lisäosat eivät ole repossa, joten asennus ja API-avaimet ovat ympäristökohtaisia. Tuotanto- ja dev-ympäristöille käytetään eri widgettejä ja hostname-rajauksia; salaista avainta ei tallenneta versionhallintaan.

Automaattisessa dev-testauksessa voi käyttää Cloudflaren dokumentoimia testiavaimia (`1x00000000000000000000AA` / `1x0000000000000000000000000000000AA`), jotka hyväksyvät varmennuksen ennustettavasti kaikilla paikallisilla hosteilla. Testiavaimia ei saa siirtää tuotantoon.

Debug-lokia ei pidetä päällä normaalikäytössä: lisäosan loki tallentaisi WordPressin asetuksiin enintään 50 viimeisimmän tarkistuksen ajan, onnistumisen, virhekoodin, IP-osoitteen ja sivupolun ilman aikaperusteista automaattipoistoa. Turnstilen tietosuojavaikutukset ja julkaistava teksti on dokumentoitu [`docs/tietosuoja.md`](tietosuoja.md):ssä ja sisäinen käsittelytoimi [`docs/tietosuoja-kasittelytoimet.md`](tietosuoja-kasittelytoimet.md):ssä.

> Turnstile ei korvaa palvelintason kirjautumisrajoitusta. Jos hyökkäys siirtyy kirjautumiseen, salasanan palautukseen, WooCommerceen tai bbPressiin, suojaus arvioidaan kyseiselle lomakkeelle erikseen eikä integraatioita kytketä päälle varmuuden vuoksi.

### Henkilötunnuksen muotoiset käyttäjätunnukset (#726)

Käyttäjätunnus näkyy sivuston ylläpidossa ja voi päätyä kirjoittajan osoitteeseen, joten uusi tunnus ei saa olla henkilötunnuksen muotoinen (esim. `ppkkvv-nnnX`). Tunnistus vaatii kelvollisen päivän ja kuukauden, välimerkin (`-`, `+`, `A`–`F`, `U`–`Y`), kolme numeroa ja tarkistemerkin, isoista ja pienistä kirjaimista riippumatta ja myös osana pidempää tunnusta, vaikka tunnuksen ympärillä olisi kirjaimia tai numeroita. Tarkistemerkin oikeellisuutta ei vaadita, koska väärin kirjoitettukin henkilötunnus on henkilötieto.

- **WordPressin rekisteröityminen** (`registration_errors`) ja **WooCommercen tilin luonti, kun tunnus kirjoitetaan itse** (`woocommerce_registration_errors`): rekisteröityminen hylätään selkeällä suomenkielisellä ilmoituksella.
- **WooCommercen automaattisesti muodostama tunnus** (nimestä tai sähköpostin alkuosasta, `woocommerce_new_customer_username`): korvataan neutraalilla tunnuksella `asiakas-nnnnnn`, koska asiakas ei itse valinnut sitä eikä virheilmoitus auttaisi. Myös lähtötiedot (sähköpostin alkuosa, etu- ja sukunimi) tarkistetaan, koska WooCommerce poistaa tunnuksesta `+`-merkin ennen tarkistusta.
- **REST-rajapinta** (`POST /wp/v2/users`): selkeä virhe tilakoodilla 400 (`rest_request_before_callbacks`).
- **Muu suora käyttäjän luonti** (esim. WP-CLI tai toinen lisäosa, joka kutsuu `wp_insert_user()`-funktiota): viimeinen varmistus `wp_pre_insert_user_data`-suotimessa pysäyttää uuden käyttäjän WordPressin omaan yleiseen virheeseen. Olemassa olevien käyttäjien päivityksiin se ei koske.
- **Ylläpidon Lisää käyttäjä** (`user_profile_update_errors` uudelle käyttäjälle): sama ilmoitus.

Olemassa oleviin tunnuksiin ei kosketa: käyttäjät ovat valinneet ne itse, eikä WordPress salli tunnuksen vaihtoa hallinnan kautta. Havaittua tunnusta ei tallenneta eikä lokiteta. Esto on henkilötietojen suojaa eikä roskapostisuojaa, joten se ei riipu yleisestä `rytkoset_theme_enable_security_hardening`-kytkimestä; sen voi kytkeä pois omalla suotimellaan `rytkoset_theme_block_personal_id_usernames`. Toteutus: `inc/security.php`; testit `tests/SecurityHardeningTest.php`.

### CSV-kaavainjektion esto (osallistujavienti)

Osallistujalistan CSV-vienti (`Events > Participants`, `inc/event-participants-admin.php`) sisältää osallistujien itse syöttämiä kenttiä (nimi, sähköposti, puhelin, ruokavalio/huomiot, yhteyshenkilö). Taulukkolaskenta (Excel, LibreOffice, Google Sheets) tulkitsee `=`, `+`, `-`, `@` tai sarkain-/rivinvaihtomerkillä alkavan solun **kaavaksi**, joten haitallinen ilmoittautuja voisi piilottaa CSV:hen ajettavan kaavan (CSV-injektio, CWE-1236).

- **Neutralisointi:** `rytkoset_theme_csv_neutralize_formula()` lisää kaavamerkillä alkavan solun eteen heittomerkin (`'`). Taulukkolaskenta käsittelee sen tekstimerkkinä ja piilottaa sen, joten esim. puhelinnumero `+358401234567` näkyy normaalisti mutta `=HYPERLINK(...)` jää passiiviseksi tekstiksi. Sovelletaan jokaiseen datasoluun `array_map`-kutsulla ennen `fputcsv`:ää.

> Manuaalinen tarkistus: lisää osallistujaksi nimi tai huomio-kenttä arvolla `=1+1` tai `@SUM(...)`, vie CSV ja avaa Excelissä — solu näkyy tekstinä (`'=1+1`), ei laskettuna kaavana. Tavalliset `+`-alkuiset puhelinnumerot näkyvät oikein.

### Ilmoittautumislomakkeen lähetysrajoitus (mail abuse)

Maksuttoman tapahtuman julkinen ilmoittautumislomake (`inc/event-registrations.php`) lähettää onnistuneesta lähetyksestä kuittisähköpostin. Ilman rajoitusta honeypotin ohittava botti voisi lähettää lomakkeen toistuvasti ja synnyttää rajattomasti kuittiviestejä (uhrin postilaatikon pommitus, isännän ~18 sähköpostia/h -rajan polttaminen) ja ilmoittautumistietueita.

- **Per-IP-throttle:** rullaava ikkuna (oletus 5 lähetystä / 10 min) `REMOTE_ADDR`-osoitetta kohden, tallennettuna transienttiin. Sama yhteinen rajoitin (`rytkoset_theme_is_ip_rate_limited()`, `inc/rate-limit.php`, #737) kuin chatissa ja palautelomakkeessa, kullakin oma kiintiö: laskurin päivitys tehdään lyhyen tietokantalukon alla, ja IPv6-osoitteet niputetaan /64-etuliitteeseen. Rajan ylittävä lähetys hylätään ennen tallennusta ja sähköpostia. Tavallinen yksittäinen ilmoittautuminen ei osu rajaan. Säädettävissä suodattimilla `rytkoset_theme_event_registration_rate_limit` ja `rytkoset_theme_event_registration_rate_limit_window`.
- **Rajoitteet:** vain `REMOTE_ADDR` (väärennettäviä forwarded-otsakkeita ei luoteta). Käänteisen proxyn takana raja kohdistuu proxyn IP:hen, mikä heikentää suojaa — tämä on palvelintason huoli. IP-kierrätys voi kiertää rajan, joten kyseessä on kevyt mitigaatio, ei tae.

Yhteinen kiintiölukko yrittää ensin kerran ja tekee oletuksena enintään 20 uusintayritystä 100 ms välein. Suodatin `rytkoset_theme_rate_limit_lock_retries` ohjaa uusintojen määrää ja `rytkoset_theme_rate_limit_lock_retry_delay_us` niiden välistä odotusta mikrosekunteina. Negatiiviset suodatinarvot käsitellään nollana. PHPUnitin varatun lukon testit ohittavat uusinnat tai niiden välisen odotuksen. Chatin määräaikatesti simuloi ajan kulumisen chatin kellosuodattimella.

### Chat-rajapinnan väärinkäytön ja kuluriskin esto

`rytkoset/v1/chat` ([`inc/chat.php`](../wp-content/themes/rytkoset-theme/inc/chat.php)) on teeman ensimmäinen julkinen REST-reitti, joka kutsuu maksullista kolmannen osapuolen tekoälyrajapintaa (Mistral). Ilman rajoituksia botti tai skripti voisi ajaa rajattomasti API-kuluja tai käyttää reittiä väärin.

- **Nonce:** pyyntö vaatii voimassa olevan `wp_rest`-noncen (`X-WP-Nonce`-otsake). Nonce ei yksin todista, että kutsu tulee sivustolta: kirjautumattoman kävijän nonce on sama kaikille anonyymeille ja näkyy sivun lähdekoodissa (#749).
- **Origin-tarkistus (#749):** WordPressin REST heijastaa minkä tahansa `Origin`-otsakkeen CORS-vastaukseen, joten käsittelijä hylkää itse pyynnön, jonka `Origin` ei ole oma sivusto (HTTP 403). Estää vieraan sivun ajamasta chattia kävijöidensä selaimista; ei pysäytä skriptiä, joka väärentää tai jättää otsakkeen pois.
- **Yleinen API-kutsukatto (#749):** koko sivuston yhteinen katto Mistralille lähteville kutsuyrityksille (oletus 120 / tunti ja 500 / vuorokausi), koska IP-kohtaisen rajan voi kiertää osoitteita vaihtamalla. Ylitys → HTTP 503. Laskurin päivitys tehdään tietokantalukon alla (#737), mutta katto rajaa vain kutsujen määrää, joten kova kuukausikatto asetetaan lisäksi palveluntarjoajan hallintapaneelissa.
- **Pyynnön aikabudjetti (#749):** yhden pyynnön kaikki API-kutsut jakavat 40 sekunnin määräajan, jottei yksi pyyntö varaa PHP-työntekijää minuutiksi tai pidempään.
- **Per-IP rate limit:** yhteinen rullaava ikkuna transientilla ja tietokantalukolla (#737), oletus 20 viestiä / IP / tunti (`REMOTE_ADDR` vain — välityspalvelinotsakkeisiin ei luoteta; IPv6-osoitteet niputetaan /64-etuliitteeseen, #749). Ylitys → HTTP 429. Säädettävissä suodattimilla `rytkoset_theme_chat_rate_limit` / `rytkoset_theme_chat_rate_window`.
- **Syöte- ja vastausrajat:** viestin merkkiraja (1000), historian pituus (8 viestiä), pyynnön viestilistan enimmäispituus (100, #749) ja vastauksen `max_tokens` (800) rajaavat yhden kutsun kulua.
- **Ylläpitäjän kytkin:** chatti voidaan sulkea kokonaan Customizerista (*Ulkoasu → Mukauta → Tukichatti*), jolloin sekä widget että REST-reitti poistuvat käytöstä.
- **Avain ei vuoda:** API-avain luetaan vain palvelimella `wp-config.php`-vakiosta eikä koskaan päädy vasteeseen tai lokiin (paitsi tekninen virheviesti `WP_DEBUG`-tilassa, ei koskaan itse avainta).

> Dokumentoitu tarkemmin [`docs/chat.md`](chat.md):ssä (#412–#414).

### Testaus dev-ympäristössä

Kirjautuneena ulos:

- `https://dev.rytkoset.net/wp-json/wp/v2/users` → `rest_no_route` (404), ei käyttäjälistaa.
- `https://dev.rytkoset.net/?author=1` → ohjaus etusivulle.
- `https://dev.rytkoset.net/wp-sitemap-users-1.xml` → 404; `https://dev.rytkoset.net/wp-sitemap.xml`-hakemistossa ei users-riviä (muut sitemapit näkyvät).
- Tuntematon käyttäjänimi/sähköposti ja olemassa olevan tunnuksen väärä salasana → sama yleinen kirjautumisvirhe, joka ei sisällä syötettyä tunnistetta. Tyhjä kenttä → edelleen kenttäkohtainen virhe.
- `https://dev.rytkoset.net/xmlrpc.php` (POST `system.listMethods`) → ei `pingback.ping`-metodia; todennetut metodit palauttavat virheen.
- `curl -I https://dev.rytkoset.net/` → neljä tietoturvaotsaketta näkyvät; `X-Pingback` puuttuu.
- Rekisteröityminen `.casino`-osoitteella → hylätään virheilmoituksella; honeypot-kentän täyttäminen (esim. devtoolsilla) → rekisteröityminen estyy. Tavallinen osoite ja tyhjä honeypot → rekisteröityminen onnistuu normaalisti.
- Turnstile näkyy rekisteröintilomakkeen levyisenä ilman leikkautumista tai vaakavieritystä työpöydällä ja mobiilissa. Lähetyspainike vapautuu vasta onnistuneen haasteen jälkeen.
- Puuttuva, epäonnistunut, vanhentunut tai jo käytetty Turnstile-tunniste ei luo käyttäjää. Onnistunut varmennus luo käyttäjän ja säilyttää vapaaehtoisen uutiskirjevalinnan.
- Kirjautuminen, salasanan palautus, WooCommerce-kassa ja bbPress toimivat ennallaan ilman Turnstile-widgettiä.

Kirjautuneena: wp-admin ja blokkieditori toimivat normaalisti.

## Käyttöönoton tietoturva (GitHub Actions)

Teema viedään dev- ja tuotantoympäristöön GitHub Actions -työnkuluilla ([`deploy-dev.yml`](../.github/workflows/deploy-dev.yml), [`deploy-production.yml`](../.github/workflows/deploy-production.yml)). Molemmat käyttävät kolmannen osapuolen FTPS-deploy-actionia ja saavat FTPS-tunnukset GitHub-secretteinä (dev: `FTP_*`, tuotanto: `PROD_FTP_*`). Jos action viitataan **muuttuvalla** versiotagilla (esim. `@v4.4.0`), tagin uudelleenkohdennus tai actionin toimitusketjun kompromissi voisi vuotaa deploy-tunnukset tai muuttaa vietäviä tiedostoja kesken hyväksytyn julkaisun (supply chain, CWE-829).

- **SHA-pinnays:** kaikki actionit — sekä kolmannen osapuolen `SamKirkland/FTP-Deploy-Action` että first-party `actions/checkout` ja `shivammathur/setup-php` — on kiinnitetty tarkistettuun commit-SHA:han, ja perään on kommentoitu vastaava versio (esim. `@110f9186…c287 # v4.4.0`). SHA on muuttumaton, joten ajettava koodi ei voi vaihtua tagin alta.
- **Versiopäivitykset tarkoituksella:** kun action päivitetään, vaihdetaan SHA uuteen tarkistettuun arvoon ja päivitetään versiokommentti. Secrettejä käyttävissä askelissa ei käytetä `@v*`-tageja. Versiokommentti pitää Dependabotin/manuaalisen päivityksen luettavana.
- **Ops-jatkotoimi:** jos tagit olivat aiemmin alttiina, harkitse tuotannon FTPS-tunnusten (`PROD_FTP_*`) rotaatiota pinnauksen jälkeen. Tarkista ja päivitä pinnatut SHA:t hallitusti.

> Toteutettu PR #369:ssä (Codex-scanin löydökset 2 ja 5; tiketit #348 ja #349).

## Palvelintason checklist (ylläpito)

Nämä eivät ole teemakoodia. Tee ja ylläpidä palvelimella / WordPress-adminissa.
Tuotannon tila todennetaan ja tarkistuspäivä kirjataan jatkotiketissä [#564](https://github.com/Alpine78/rytkoset-wp/issues/564); rastit jätetään avoimiksi, kunnes kukin kohta on käytännössä tarkistettu.

### Kirjautumissuojaus (tärkein)

- [ ] **Kaksivaiheinen tunnistautuminen (2FA)** ylläpitäjätileille.
- [ ] **Kirjautumisyritysten rajoitus** (brute-force-suoja) — liitännäinen tai palvelintason rajoitus.
- [ ] **Käyttäjä- ja roolihygienia:** mahdollisimman vähän admin-tilejä; tarkista olemassa olevat käyttäjät säännöllisesti.
- [ ] **Vahvat salasanat** varmistettu kaikilla tileillä.

### wp-login-sivun piilottaminen

Login-URL:n vaihtaminen on "security through obscurity" — vähentää bottiliikennettä, mutta ei korvaa oikeita kontrolleja. Teemassa on lisäksi oma `wp-login.php`-uudelleensuunnittelu ([`inc/login.php`](../wp-content/themes/rytkoset-theme/inc/login.php)), jonka kanssa piilotusliitännäinen voi olla ristiriidassa. **Matala prioriteetti** — panosta ensin 2FA:han ja kirjautumisrajoitukseen.

### Päivitykset ja varmuuskopiot

- [ ] WP-core, liitännäiset ja teema ajan tasalla; päivitysrutiini sovittu. (Suurin yksittäinen riski WP-sivustoilla.)
- [ ] Säännölliset varmuuskopiot ja palautus testattu.

### HTTP-suojaus (palvelin / `.htaccess`)

- [ ] **HTTPS pakotettuna.**
- [ ] **HSTS** (`Strict-Transport-Security`) — vain HTTPS:n yli.
- [ ] **Content-Security-Policy** — vaatii huolellisen määrittelyn wp-adminin, WooCommercen ja käytössä olevan maksupalvelun komponenttien vuoksi; rakennetaan asteittain (report-only ensin).
- [ ] **PHP-tiedostojen suoritus estetty** `wp-content/uploads/`-kansiossa.

### wp-config.php

- [ ] `DISALLOW_FILE_EDIT` päällä (estää teema-/plugin-editorin wp-adminissa).
- [ ] Suolakkeet (`AUTH_KEY` ym.) kunnossa ja uniikit.
- [ ] Tiedosto-oikeudet tarkistettu.

## Tietoturvakatselmus 12/2026 (#736)

Täydentää 12.11.2026 katselmuksen, joka kattoi tukichatin, jäsenyyden ja kassan, tapahtumat ja lomakkeet sekä mekaanisen grep-inventaarion. Tämä kierros kattoi kolme puuttunutta aluetta commitista `b714ef4`:

1. **Sisällön pääsynhallinta ja ylläpitotyökalut:** jäsenille rajatut sivut, digilehdet, SEO-meta, tuotesynkronointi, uutiskirje, käyttäjien luetteloinnin esto, ylläpitonäkymät, `maintenance.php` ja MU-plugin.
2. **Templaattien tulostus ja frontend-JS:** juuritason templaatit, `template-parts/`, bbPress- ja WooCommerce-ohitukset, jakopainikkeet, JSON-LD, galleria ja PhotoSwipe.
3. **CI/CD, riippuvuudet ja testisarja:** workflowt, `composer audit`, vendoroidun PhotoSwipen versio, git-historian salaisuusskannaus, `phpcs`-hiljennykset sekä testien ja CI:n kestot.

**Menetelmä:** kaksi riippumatonta läpikäyntiä (Codex alueittain ja Claude) ja jokaisen havainnon tarkistus koodista. Osa havainnoista toistettiin paikallisessa Docker-ympäristössä oikeilla HTTP-pyynnöillä, osa on todennettu vain koodista ja osa odottaa varmistusta. Koottu havaintolista katselmoitiin vielä toisella kierroksella.

**Havainnot:** hyödynnettävissä olevat tai varmistusta odottavat havainnot (7 kpl) käsitellään yksityisesti, eikä niitä kuvata julkisessa repossa ennen korjausta. Julkiset jatkotiketit:

| Tiketti | Aihe | Vakavuus |
| --- | --- | --- |
| #776 | Kehitysriippuvuuksien (PHPCS, PHPCSUtils, WPCS) julkaistut tietoturvatiedotteet; eivät päädy palvelimelle | info |
| #777 | Workflow-oikeuksien kirjaus ja `.gitignore`-suojat | matala |
| #778 | Lukko-odotustestien nopeutus | info |
| #779 | `phpcs`-hiljennysten perustelut | info |
| #780 | Rajausvalinta tukemattomilla sivupohjilla ja upotetun median julkisuus | matala |
| #781 | Käyttäjätunnisteiden näkyvyys oEmbedissä ja salasanan palautuksessa | matala |

**Yksityisesti käsiteltäviä havaintoja lukuun ottamatta tarkistetuissa kohdissa ei havaittu muita puutteita:** REST-sisällön tyhjennys, syötteet, otteet, oEmbed-ote, SEO-kuvaus, Open Graph ja JSON-LD, chatin lähderajaus, digilehden ostajan ja manuaalisen oikeuden tarkistus, tuotesynkronoinnin oikeus- ja nonce-tarkistukset sekä polkujen sallittujen listat, ylläpitonäkymien palvelinpuolen tarkistukset, `maintenance.php`, MU-plugin, JSON-LD-skriptin rajaus, hakutermin tulostus sekä workflowjen triggerit, syötteiden käyttö skripteissä, SHA-pinnaus ja salaisuuksien käsittely. Git-historian 1 062 commitia ja 397 viitettä skannattiin säännöllisillä lausekkeilla (rajallinen kattavuus): löytyi vain testiarvoja. Teeman ja `maintenance.php`:n `phpcs`-hiljennyksistä (165 + 5 kpl) yhdenkään takaa ei löytynyt turvatonta riviä.

**Ei tarkistettu (estynyt, ylläpitäjä hyväksynyt kirjatuiksi rajoituksiksi 14.12.2026):** tuotannon välimuistit, tuotannon lisäosa-asetukset (Rank Math, AcyMailingin julkiset lomakkeet), tuotannon sisältörakenne, palvelimen FTPS-varmenne sekä WooCommercen hyvitysten ja oikeuksien peruutuksen ajonaikainen käytös. `composer audit` kattaa vain kehitysriippuvuudet: WordPress-core ja lisäosat eivät ole repossa.

**Kestot (PHP 8.3, 1 385 testiä):** testien yhteenlaskettu aika 10,5 s, josta 10,0 s viidessä lukon aikakatkaisua odottavassa testissä (#778). Paikallinen ajo konttikäynnistyksineen 17,9 s. CI:n `php-lint`-työ 21–35 s, josta PHPUnit 5–7 s ennen #737:ää ja 14 s sen jälkeen. Asennus, lint ja PHPCS vievät kukin 2–6 s. Kestot eivät yksin osoita testejä päällekkäisiksi, eikä tarpeettomia testejä tunnistettu.

## Yhteys tietosuojaan

Tietoturva on edellytys tietosuojalle. Kun arvioit tämän dokumentin kohtia, tarkista yhteensopivuus [tietosuoja.md](tietosuoja.md):n kanssa erityisesti henkilötietojen (ilmoittautumiset, jäsenyydet, tilaukset) suojaamisen osalta.
