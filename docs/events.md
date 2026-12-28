# Tapahtumat

Tämä dokumentti kokoaa tapahtumakokonaisuuden nykyisen toteutuksen, käyttöönoton ja ylläpidon toimintamallin.

Osallistujanäkymän sarakkeet, suodattimet, CSV-vienti ja anonymisointi on
kuvattu erikseen tiedostossa
[event-participants-admin.md](event-participants-admin.md). Lähetysjono,
tuntiraja ja viestiloki on kuvattu tiedostossa
[event-participants-messaging.md](event-participants-messaging.md). Näin tämä
päädokumentti voi keskittyä tapahtuman ja ilmoittautumisen perusmalliin.

## Nykyinen rajaus

Tapahtumakokonaisuus on tässä vaiheessa kevyt MVP:

- tapahtumat ovat teeman rekisteröimä `rytkoset_event`-sisältötyyppi
- tapahtuman perustiedot tallennetaan post metaan
- tapahtuman julkinen sisältö kirjoitetaan WordPress-editorissa
- ilmaisten tapahtumien ilmoittautumisille on oma ei-julkinen `event_registration`-sisältötyyppi
- maksuttomien tapahtumien sivulla voidaan näyttää ilmoittautumislomake, jonka tiedot tallentuvat ilmoittautumisiksi
- maksuttoman tapahtumailmoittautumisen jälkeen ilmoittautujalle lähetetään kevyt kuittisähköposti
- jos tapahtumalle on asetettu järjestäjäilmoitusten vastaanottajat, sama ilmoittautuminen lähettää heille erillisen ilmoituksen
- maksullisen tapahtuman ilmoittautuminen ja maksaminen ohjataan WooCommerce-tuotteelle
- osallistujat näkee tapahtumakohtaisesti `Tapahtumat > Osallistujat` -näkymästä, joka yhdistää ilmaiset ja maksulliset ilmoittautumiset
- Tampere 2026 -tilausten moniosallistujatiedot normalisoidaan samaan osallistujanäkymään

Tapahtuma ei siis vielä ole erillinen täysi ilmoittautumisjärjestelmä. WordPress-tapahtuma kertoo tapahtumasta. Ilmaisten tapahtumien oma ilmoittautumisrakenne, lomakkeen käyttöliittymä sekä perustason validointi ja tallennus ovat valmiina. WooCommerce hoitaa ostamisen sekä ilmoittautumistiedot silloin, kun tapahtumaan on linkitetty maksutuote.

## Tekninen perusrakenne

Tapahtumat rekisteröidään teemassa tiedostossa `wp-content/themes/rytkoset-theme/inc/events.php`.

### Sisältötyyppi

- Post type: `rytkoset_event`
- Julkinen arkisto: `/tapahtumat/`
- URL-rakenne: `/tapahtumat/{tapahtuman-polku}/`
- REST-tuki on käytössä, jotta tapahtumia voi muokata lohkoeditorilla.
- Tuetut WordPress-ominaisuudet:
  - otsikko
  - sisältö
  - ote
  - artikkelikuva
  - custom fields

Tapahtumien yksittäinen näkymä tulee tiedostosta
`single-rytkoset_event.php` ja arkisto tiedostosta
`archive-rytkoset_event.php`.

### Ilmoittautumisten sisältötyyppi

Ilmaisten tapahtumien ilmoittautumisia varten teemassa on ei-julkinen sisältötyyppi:

- Post type: `event_registration`
- Admin-nimi: `Ilmoittautumiset`
- Näkyy WordPress-adminissa `Tapahtumat`-valikon alla
- Ei julkista arkistoa, yksittäissivua, hakunäkyvyyttä tai REST-näkymää

Yksi `event_registration` vastaa yhtä ilmoittautumista. Tavallisessa
tapahtumassa se on yksi osallistuja; määräkenttää käyttävässä tapahtumassa
sama ilmoittautuminen voi edustaa useampaa henkilöä.

### Metakentät

Tapahtuman lisätiedot tallennetaan WordPressin post metaan:

| Kenttä ylläpidossa | Meta-avain                   | Muoto / arvot                        | Käyttö                                    |
| ------------------ | ---------------------------- | ------------------------------------ | ----------------------------------------- |
| Tapahtumapäivä     | `_rytkoset_event_date`       | `YYYY-MM-DD`, esim. `2026-08-29`     | Arkiston järjestys ja julkinen päivämäärä |
| Alkamisaika        | `_rytkoset_event_start_time` | `HH:MM`, esim. `11:30`               | Julkinen tapahtumatieto                   |
| Päättymisaika      | `_rytkoset_event_end_time`   | `HH:MM`, esim. `18:00`               | Julkinen tapahtumatieto, valinnainen      |
| Paikka             | `_rytkoset_event_location`   | vapaa teksti                         | Julkinen tapahtumatieto                   |
| Maksullisuus       | `_rytkoset_event_fee_type`   | `free`, `paid` tai tyhjä             | Julkinen hintatieto                       |
| Hintateksti        | `_rytkoset_event_price_text` | vapaa teksti, esim. `49 € / henkilö` | Julkinen hintatieto                       |
| Ilmoittautumisen määräpäivä | `_rytkoset_event_registration_deadline` | `YYYY-MM-DD` | Maksuttoman tapahtuman lomakkeen sulkeminen |
| Maksutuote         | `_rytkoset_event_product_id` | WooCommerce-tuotteen ID              | Linkki ilmoittautumis-/maksutuotteeseen   |
| Järjestäjäilmoitusten vastaanottajat | `_rytkoset_event_organizer_notification_recipients` | sähköpostiosoitteet, yksi per rivi | Järjestäjäilmoitusten vastaanottajat sekä maksullisen tapahtuman tilauksista että maksuttoman lomakkeen ilmoittautumisista; tyhjä kenttä = ei ilmoitusta |
| Kysy ruokavalio | `_rytkoset_event_collect_diet` | puuttuva tai `no` | Puuttuva näyttää ruokavaliokentän ja mainitsee ruokarajoitteet GDPR-ilmoituksessa; `no` piilottaa kentän ja jättää ruokarajoitteet pois ilmoituksesta |
| Näytä tapahtuma Googlen tapahtumahaussa | `_rytkoset_event_schema_enabled` | puuttuva tai `no` | Puuttuva tuottaa Event-rakennedatan; `no` jättää Event-rakennedatan pois |
| Lisävalinta käytössä | `_rytkoset_event_choice_enabled` | `yes` tai puuttuva | Näyttää maksuttomalla lomakkeella pakollisen valintalistan |
| Lisävalinnan otsikko | `_rytkoset_event_choice_field_label` | vapaa teksti | Valintalistan otsikko, oletus `Lähtöpaikka` |
| Lisävalinnan vaihtoehdot | `_rytkoset_event_choice_options` | yksi vaihtoehto per rivi | Valintalistan sallitut arvot |
| Kysy määrä | `_rytkoset_event_collect_quantity` | `yes` tai puuttuva | Näyttää maksuttomalla lomakkeella määräkentän |
| Määräkentän otsikko | `_rytkoset_event_quantity_field_label` | vapaa teksti | Määräkentän otsikko, oletus `Matkustajien määrä` |

Tallennuksessa tarkistetaan nonce, käyttäjän `edit_post`-oikeus ja kenttäkohtaiset muodot. Tyhjä kenttä poistaa vastaavan metatiedon. Maksutuotteen linkityksellä on lisäksi oma oikeusrajansa (#745): tuotteen on oltava tapahtuman ilmoittautumistuote tai käyttäjällä on oltava oikeus muokata tuotetta. Katso `docs/woocommerce-event-product-link.md`.

### Ilmoittautumisten metakentät

Ilmoittautumisen tiedot tallennetaan WordPressin post metaan:

| Kenttä ylläpidossa           | Meta-avain                              | Muoto / arvot                       | Käyttö                                                        |
| ---------------------------- | --------------------------------------- | ----------------------------------- | ------------------------------------------------------------- |
| Tapahtuma                    | `_rytkoset_registration_event_id`       | `rytkoset_event`-postauksen ID      | Viittaus tapahtumaan                                          |
| Osallistujan nimi            | `_rytkoset_registration_name`           | vapaa teksti                        | Osallistujalista ja admin-otsikko                             |
| Sähköposti                   | `_rytkoset_registration_email`          | sähköpostiosoite                    | Yhteydenpito ja myöhempi vahvistus                            |
| Ruokarajoitteet ja allergiat | `_rytkoset_registration_diet`           | vapaa teksti                        | Käytännön järjestelyt                                         |
| Lisätieto                    | `_rytkoset_registration_notes`          | vapaa teksti                        | Ylläpidon lisätiedot                                          |
| Tila                         | `_rytkoset_registration_status`         | `pending`, `confirmed`, `cancelled` | Ilmoittautumisen käsittelytila                                |
| Lisävalinta                  | `_rytkoset_registration_choice`         | tapahtuman vaihtoehdoista validoitu teksti | Esimerkiksi bussin lähtöpaikka                   |
| Määrä                        | `_rytkoset_registration_quantity`       | kokonaisluku 1–10 oletusrajalla     | Ilmoittautumisen henkilö- tai kappalemäärä                     |
| GDPR-hyväksyntä              | `_rytkoset_registration_gdpr_consent`   | Unix-aikaleima                      | Tallennetaan, kun käyttäjä hyväksyy tietosuojakäytännön (#38) |
| Anonymisointiaika            | `_rytkoset_registration_anonymized_at`  | MySQL-aikaleima                     | Tallennetaan, kun henkilötiedot anonymisoidaan (#250)         |
| Ilmoittautumisen lähde       | `_rytkoset_registration_source`         | `web_form`, `manual`               | `web_form` = julkinen lomake, `manual` = ylläpitäjän käsin lisäämä (#665). Tyhjä = vanha rivi, tulkitaan `web_form`. |
| Henkilötiedon lähde          | `_rytkoset_registration_personal_data_source` | vapaa teksti, max 200 merkkiä | Vain käsin lisättäessä: mistä tieto on saatu, kun se ei tule rekisteröidyltä itseltään (#665). Tyhjennetään anonymisoinnissa. |
| Informoinnin tila            | `_rytkoset_registration_informed_status` | `not_informed`, `informed`         | GDPR 14 art: onko rekisteröityä informoitu, kun tieto on saatu muualta (#665). Ei suostumusmerkintä. |
| Informointiaika              | `_rytkoset_registration_informed_at`    | Unix-aikaleima                      | Johdettu: leimataan kerran, kun tila muuttuu `informed`-arvoon; poistetaan jos tila palautetaan (#665). |

Ilmoittautumisen otsikko muodostetaan automaattisesti muodossa `Osallistujan nimi - Tapahtuman nimi`, jotta admin-lista pysyy luettavana.

### Palautekyselyn metakentät (#666)

| Kenttä ylläpidossa | Meta-avain | Muoto / arvot | Käyttö |
| ------------------ | ---------- | ------------- | ------ |
| Palautekyselyn tila | `_rytkoset_event_feedback_mode` | `disabled` (puuttuva, oletus), `manual`, `automatic` | Ohjaa lomakkeen avoinna oloa ja lähetystapaa |
| Automaattinen lähetysaika | `_rytkoset_event_feedback_send_at` | `Y-m-d\TH:i`, sivuston aikavyöhyke | Pakollinen vain `automatic`-tilassa; validoidaan tapahtumapäivän jälkeiseksi |
| Palautteen määräpäivä | `_rytkoset_event_feedback_deadline` | `YYYY-MM-DD`, valinnainen | Tyhjänä kysely pysyy avoinna toistaiseksi |
| Johdantoteksti | `_rytkoset_event_feedback_intro` | vapaa teksti, max 500 merkkiä | Näytetään lomakkeella ja palautepyynnön viestissä |
| Ilmoita järjestäjille uusista vastauksista | `_rytkoset_event_feedback_notify_organizers` | `yes` tai puuttuva (oletus) | Päällä ollessaan lähettää jokaisesta vastauksesta sähköpostin tapahtuman `_rytkoset_event_organizer_notification_recipients`-osoitteisiin (sama kenttä kuin muissakin järjestäjäilmoituksissa) |
| Jonotettu | `_rytkoset_event_feedback_queued_at` | MySQL-aikaleima | Kirjoitetaan vain lähetyspoluissa, ei asetusten tallennuksessa — pitää "jo jonotettu" -tilan näkyvissä eikä anna sen kadota asetusmuutoksessa |

Palautevastaus tallennetaan omaan, ei-julkiseen `event_feedback`-sisältötyyppiin (meta-avaimet `_rytkoset_feedback_event_id`, `_rytkoset_feedback_rating`, `_rytkoset_feedback_well`, `_rytkoset_feedback_improve`, `_rytkoset_feedback_wishes`) — ei koskaan nimeä, sähköpostia, käyttäjä-, ilmoittautumis- tai tilaustunnistetta. Katso [event-feedback.md](event-feedback.md).

### Julkinen näkyminen

Yksittäisellä tapahtumasivulla näytetään:

- tapahtuman artikkelikuva ja otsikko
- editoriin kirjoitettu sisältö
- maksuttoman tapahtuman ilmoittautumislomake, jos tapahtuma on merkitty maksuttomaksi, siihen ei ole linkitetty maksutuotetta ja ilmoittautumisen määräpäivää ei ole ohitettu — lomake sisältää GDPR-tietosuojatekstin ja pakollisen hyväksyntächeckboxin (#38) sekä tapahtumalle valitut lisävalinta-, määrä- ja ruokavaliokentät; onnistumisen jälkeen lomake korvataan vahvistusosiolla, joka näyttää tapahtuman tiedot (#32), ilmoittautujalle lähetetään tekstimuotoinen kuittisähköposti (#107) ja tapahtuman järjestäjäilmoitusten vastaanottajille oma ilmoitus (#638)
- sivupalkin yhteenvetokortti, jos tapahtumalla on perustietoja tai maksutuote
- jakopainikkeet

Yhteenvetokortissa näytetään täytetyt perustiedot:

- päivämäärä
- kellonaika tai aikaväli
- paikka
- hinta
- ilmoittautumisen määräpäivä, jos sellainen voidaan päätellä tapahtumalta tai linkitetyltä tuotteelta ja tapahtumapäivä ei ole vielä mennyt; määräpäivän jälkeen mutta ennen tapahtumaa tekstinä on `Ilmoittautuminen päättyi`
- `Ilmoittaudu ja maksa` -painike, jos tapahtumaan on linkitetty
  ostettavissa oleva maksutuote

Jos linkitetyn WooCommerce-tuotteen ilmoittautuminen on päättynyt tai tuote ei muuten ole ostettavissa, tapahtumasivu näyttää tilaviestinä syyn eikä tarjoa aktiivista maksupainiketta.

Myös tapahtuma-arkiston **Ilmoittautuminen avoinna** -merkki seuraa linkitetyn
tuotteen saatavuutta: merkki näytetään vain, kun tuotteella ei ole
ilmoittautumisen estävää syytä. Määräpäivää ei kovakoodata sivupohjaan.

### Google-tapahtumahaku ja rakennedata

Julkaistu tapahtuma tuottaa oletuksena schema.org/Event-rakennedatan Googlea ja muita hakukoneita varten. Ylläpidon `Tapahtuman tiedot` -laatikon valinta **Näytä tapahtuma Googlen tapahtumahaussa** kannattaa pitää päällä vain itsenäisillä tapahtumilla. Poista valinta esimerkiksi kuljetuspalvelulta, joka liittyy toiseen tapahtumaan mutta ei ole itse erillinen yleisötapahtuma.

Valinnan poistaminen jättää tapahtumasivun, arkiston, ilmoittautumisen ja tavallisen hakukonenäkyvyyden ennalleen. Se poistaa sivulta vain Event-rakennedatan. Menneen tapahtuman Event-rakennedata voi säilyä historiatietona, mutta teema ei ilmoita sille enää aktiivista `offers`-tarjousta.

**Mistä Google saa tapahtuman hinnan:** maksullisen tapahtuman rakennedatan hinta luetaan **linkitetystä WooCommerce-tuotteesta**, ei tapahtuman `Hintateksti`-kentästä. Jos tuote on variaatiotuote (esimerkiksi aikuinen ja lapsi), rakennedataan menee alin variaatiohinta — Google määrittelee kentän nimenomaan lipun alimmaksi hinnaksi. Väärä hinta hakutuloksessa korjataan siis tuotteen hinnasta, ei tapahtuman hintatekstistä. `Hintateksti` on ensisijaisesti tapahtumasivulla näkyvää esittelytekstiä, ja sitä käytetään rakennedatassa vain silloin, kun maksulliseen tapahtumaan ei ole linkitetty tuotetta **ja** teksti on pelkkä luku (esimerkiksi `20` tai `20,50`). Vapaamuotoista tekstiä kuten `Aikuiset 20 €, lapset 10 €` ei tulkita, vaan hinta jätetään tällöin pois — hintaa ei arvata.

Tapahtumien ISO-aikaleimat käyttävät WordPressin kaupunkipohjaista aikavyöhykettä. Tuotannossa asetuksen tulee olla `Europe/Helsinki`, jotta kesäajan tapahtumat saavat offsetin `+03:00`. Aikavyöhykkeen tai rakennedatan muuttamisen jälkeen tyhjennä LiteSpeedin sivuvälimuisti ennen Rich Results Testiä ja Search Consolen validointia; muuten julkinen osoite voi tarjota hetken vanhaa JSON-LD:tä.

`inc/structured-data.php` pitää Organization-solmun tunnisteena
`home_url('/#organization')`. Tapahtumasivulla teema tulostaa sen aina;
muualla vain ilman Rank Mathia, jotta samalle `@id`:lle ei synny kahta solmua.
Eventin `organizer` viittaa tähän tunnisteeseen; `endDate` lisätään vain
loppuajan ollessa asetettu. JSON-LD koodataan `wp_json_encode()`-funktiolla
Unicode säilyttäen ja kauttaviivat escapettaen (`</script>` ei saa purkaa
skriptielementtiä). Tulostuksen suodin on `rytkoset_theme_output_structured_data`.

**Roskapostisuoja (maksuton lomake):** lomakkeessa on piilotettu honeypot-kenttä ja kevyt IP-kohtainen lähetysrajoitus (oletus 5 lähetystä / 10 min samasta IP-osoitteesta). Rajan ylittävä lähetys hylätään ennen tallennusta ja kuittisähköpostia, jottei lomakkeen toistolla voi synnyttää rajatonta määrää kuittiviestejä tai ilmoittautumistietueita. Tavallinen yksittäinen ilmoittautuminen ei osu rajaan. Rajan ja aikaikkunan voi säätää suodattimilla `rytkoset_theme_event_registration_rate_limit` ja `rytkoset_theme_event_registration_rate_limit_window` (0 tai pienempi poistaa rajan). Toteutus on teeman yhteinen IP-rajoitin `rytkoset_theme_is_ip_rate_limited()` (`inc/rate-limit.php`, #737): laskuri päivitetään lyhyen tietokantalukon alla, IPv6-osoitteet niputetaan /64-etuliitteeseen, ja jos lukkoa ei saada parissa sekunnissa, lähetys hylätään rajan ylityksenä. Jos järjestäjä testaa lomaketta toistuvasti samasta verkosta ja saa viestin "Liian monta ilmoittautumisyritystä", kyse on tästä rajasta — odota aikaikkunan verran. (Käänteisen proxyn takana raja kohdistuu proxyn IP:hen; ks. `docs/tietoturva.md`.)

Aktiivisen ilmoittautumisen uusintalähetys näyttää saman vahvistuksen kuin uusi ilmoittautuminen. Uutta tietuetta tai sähköpostia ei synny. Samat tarkistukset ja lähetysrajat koskevat molempia. Salasanasuojattu tapahtuma näyttää ilmoittautumislomakkeen ja hyväksyy lähetyksen vasta, kun kävijä on avannut tapahtuman salasanalla.

**Tapahtumakohtainen katto ja kenttien pituudet (#751):** IP-rajan lisäksi yksi tapahtuma ottaa vastaan enintään 30 julkista ilmoittautumista tunnissa riippumatta IP-osoitteista (suodatin `rytkoset_theme_event_registration_event_rate_limit` saa rajojen lisäksi tapahtumatunnisteen). Paikka varataan vasta, kun kaikki tarkistukset (myös valinta ja muiden osallistujien sähköpostit) ovat läpäisseet, ja varaus tehdään lyhyen tietokantalukon alla (`rytkoset_theme_reserve_rolling_quota()`, #737 lähtien `inc/rate-limit.php`), joten rinnakkaiset pyynnöt eivät voi ylittää kattoa. Jos lukkoa ei saada parissa sekunnissa, lähetys hylätään rajan ylityksenä. Palvelin hylkää yli 100 merkin nimen ja yli 1 000 merkin ruokarajoitteet tai lisätiedot (suodatin `rytkoset_theme_event_registration_field_max_lengths`; lomakkeessa samat `maxlength`-rajat) sekä nimen, jossa on verkko-osoite. Kuitti alkaa sanoilla "Hei <nimi>," ja lähtee seuran osoitteesta, joten nimeen kirjoitettu linkki tekisi lomakkeesta roskapostin välittäjän.

Tapahtuma-arkistossa `/tapahtumat/` tapahtumat jaetaan kolmeen osioon:

1. Tulevat tapahtumat
2. Menneet tapahtumat
3. Päivämäärättömät tapahtumat

Tulevat tapahtumat näytetään lähimmästä tulevasta tapahtumasta alkaen. Menneet tapahtumat näytetään uusimmasta vanhimpaan. Päivämäärätön tapahtuma jää näkyviin, mutta se siirtyy päivämäärättömien tapahtumien osioon.

Maksutuotteeseen linkitetyn tapahtuman kortissa näytetään
`Ilmoittautuminen avoinna` vain, kun linkitetty tuote on julkaistu ja
ostettavissa. Tapahtuman voi siten pitää historiallista osallistujahallintaa
varten tuotteeseen linkitettynä myös määräpäivän jälkeen ilman virheellistä
avoimen ilmoittautumisen merkkiä.

Jos erillinen aputapahtuma, kuten yhteiskuljetus, ei toteudu eikä sitä haluta
myöhemmin menneiden tapahtumien arkistoon, siirrä se luonnokseksi. Ohjaa sen
aiempi julkinen osoite varsinaiseen tapahtumaan ja lisää toteutumatta jäämisen
tieto varsinaisen tapahtuman kuvaukseen.

Tampere 2026 -yhteiskuljetus on julkaistu omana maksuttomana tapahtumanaan.
Järjestelytoimikunnan jatkopäätöksen mukainen ilmoittautumisen määräpäivä
`2026-08-14` tallennetaan tapahtuman
`_rytkoset_event_registration_deadline`-metaan. Sukujuhlan maksutuotteella on
sama tallennettu määräpäivä, joten molemmat ilmoittautumispolut sulkeutuvat
saman päivän jälkeen.

## Uuden tapahtuman luominen ylläpidossa

1. Avaa WordPress-adminissa `Tapahtumat`.
2. Valitse `Lisää uusi`.
3. Kirjoita tapahtuman otsikko.
4. Kirjoita varsinainen tapahtumakuvaus editoriin.
5. Lisää tarvittaessa ote ja artikkelikuva.
6. Täytä sivupalkin `Tapahtumapäivä`-kenttä.
7. Täytä sivupalkin `Tapahtuman tiedot` -laatikosta tarvittavat kentät:
   - alkamisaika
   - päättymisaika
   - paikka
   - maksullisuus
   - hintateksti
   - näytetäänkö ruokavalio- ja allergiakysymys maksuttomalla lomakkeella
   - näytetäänkö sisältö Googlen tapahtumahaussa; poista valinta kuljetuspalvelulta tai muulta sisällöltä, joka ei ole itsenäinen tapahtuma
8. Jos maksuton tapahtuma käyttää lomakeilmoittautumista, täytä sivupalkin `Tapahtumapäivä`-laatikosta `Maksuttoman ilmoittautumisen määräpäivä`.
9. Jos maksuton lomake tarvitsee esimerkiksi lähtöpaikan tai osallistujamäärän,
   määritä `Ilmoittautumisen lisävalinta` -laatikossa kentän otsikko,
   vaihtoehdot ja/tai määräkenttä.
10. Jos tapahtumaan liittyy maksu, valitse sivupalkin `Maksutuote`-laatikosta oikea WooCommerce-tuote.
11. Jos haluat sähköposti-ilmoituksen jokaisesta ilmoittautumisesta, täytä
    sivupalkin `Järjestäjäilmoitukset`-laatikkoon vastuuhenkilöiden osoitteet.
    Sama kenttä toimii sekä maksuttoman lomakkeen ilmoittautumisille että
    maksullisen tapahtuman tilauksille; tyhjä kenttä tarkoittaa, ettei
    ilmoituksia lähetetä lainkaan.
12. Julkaise tai päivitä tapahtuma.
13. Tarkista julkinen tapahtumasivu ja tapahtuma-arkisto.

### Suositeltu minimitieto

Jokaiselle tapahtumalle kannattaa täyttää vähintään:

- otsikko
- kuvaus
- tapahtumapäivä
- paikka, jos tiedossa

Maksulliselle tapahtumalle kannattaa lisäksi täyttää:

- maksullisuus: `Maksullinen`
- hintateksti, esimerkiksi `49 € / henkilö`
- maksutuote, jos ilmoittautuminen tehdään WooCommercen kautta

## Ilmoittautumisten hallinta

### Yleinen malli

Ilmaisten tapahtumien ilmoittautumiset tallennetaan `event_registration`-sisältötyyppiin. Ylläpitäjä voi luoda ja muokata ilmoittautumisia käsin WordPress-adminissa kohdassa `Tapahtumat > Ilmoittautumiset`.

Julkinen ilmoittautumislomake näkyy maksuttomissa tapahtumissa, jos tapahtumaan ei ole linkitetty WooCommerce-maksutuotetta ja ilmoittautumisen määräpäivä ei ole ohitettu. Jos määräpäivä on tyhjä, lomake sulkeutuu tapahtumapäivän jälkeen. Lomake tarkistaa honeypot-kentän, noncen, tapahtuman, nimen, sähköpostiosoitteen ja GDPR-hyväksynnän ennen tallennusta. Sama sähköpostiosoite voi luoda vain yhden aktiivisen (`pending` tai `confirmed`) ilmoittautumisen samaan tapahtumaan; `cancelled`-tilainen ilmoittautuminen sallii uuden ilmoittautumisen. Uudet ilmoittautumiset tallentuvat suoraan tilaan `confirmed` (#666) — mikään ei aiemmin vaatinut ylläpitäjää käsittelemään rivejä yksitellen, joten ne jäivät käytännössä pysyvästi `pending`-tilaan, mikä olisi jättänyt esimerkiksi tulevan palautekyselyn vastaanottajajoukon tyhjäksi. Järjestäjä voi tarvittaessa yhä vaihtaa yksittäisen ilmoittautumisen tilan adminissa. Onnistuneen maksuttoman ilmoittautumisen jälkeen ilmoittautujalle lähetetään `wp_mail()`-pohjainen tekstimuotoinen kuittisähköposti, jossa kerrotaan ilmoittautumisen vastaanotosta ja näytetään tapahtuman perustiedot.

### Osallistujan käsin lisääminen (#665)

Sivuston ulkopuolella (puhelimitse, sähköpostitse, järjestäjän kautta)
ilmoittautuneen saa samaan osallistujalistaan `Tapahtumat > Osallistujat`
-sivun **Lisää osallistuja** -painikkeella. Painike avaa vakiomuotoisen
`Lisää uusi ilmoittautuminen` -näkymän; jos tapahtumavalitsimessa oli
yksittäinen tapahtuma, se tulee esivalittuna (`?rytkoset_event_id=<id>`),
jolloin myös tapahtumakohtaiset lisävalinta- ja määräkentät näkyvät heti.

- **Ilmoittautumisen lähde** on käsin lisättäessä oletuksena `Käsin lisätty`
  (`manual`). Käsin lisättyä henkilöä ei merkitä maksaneeksi eikä
  WooCommerce-osallistujaksi, ja osallistujalistalla lähde näkyy muodossa
  `Käsin lisätty`.
- **Tila** on käsin lisättäessä oletuksena `Vahvistettu`, mutta järjestäjä voi
  vaihtaa sen.
- **Henkilötiedon lähde** ja **Informoinnin tila** tallennetaan rajattuna
  tietona, kun tiedot on saatu muualta kuin rekisteröidyltä itseltään.
  Ylläpitäjän toimintoa ei merkitä rekisteröidyn suostumukseksi. Informointi
  voidaan tehdä viimeistään ensimmäisen henkilökohtaisen tapahtumaviestin
  yhteydessä, jos soveltuva poikkeus ei päde.
- **Duplikaattisuoja:** jos samalla tapahtumalla ja sähköpostilla on jo
  aktiivinen (`pending`/`confirmed`) ilmoittautuminen, tietue tallennetaan
  `cancelled`-tilassa ja ylläpitäjä saa varoituksen. Tietoinen kaksoiskappale
  sallitaan rastittamalla "Salli tietoinen kaksoiskappale" ja tallentamalla
  uudelleen.
- **Tallennus ei lähetä** verkkolomakkeen kuittia eikä järjestäjäilmoitusta.
  Tarvittava tapahtumaviestintä lähetetään erikseen `Tapahtumat > Viestintä`
  -sivulta.
- Käsin lisätty `event_registration` kuuluu samaan tapahtumakohtaiseen
  anonymisointiin ja enintään 12 kuukauden säilytysrajaan kuin muut maksuttoman
  polun ilmoittautumiset. Anonymisointi tyhjentää myös henkilötiedon lähteen;
  koodatut lähde- ja informointikentät säilyvät operatiivisena metatietona.

### Osallistumisen peruminen ja palauttaminen (#665)

`Tapahtumat > Osallistujat` -listalla `event_registration`-riveillä on
**Peru osallistuminen** -toiminto (ja `cancelled`-riveillä
**Palauta ilmoittautuminen**). Toiminto vaatii `edit_others_event_registrations`
-oikeuden, oman noncen ja selainvahvistuksen.

- Peruminen vaihtaa tilaksi `cancelled`. Tietuetta ei poisteta eikä siirretä
  roskakoriin, joten muutos on korjattavissa ja ilmoittautumishistoria säilyy.
- Palauttaminen vaihtaa tilan takaisin `confirmed`-arvoon.
- Peruttu henkilö poistuu aktiivisesta osallistujamäärästä, tapahtumaviestien
  vastaanottajista ja tulevan palautepyynnön kohderyhmästä, mutta löytyy
  edelleen **Peruttu**-suodattimella.
- Peruminen ei ole tietosuoja-asetuksen mukainen poistopyyntö; henkilötiedot
  anonymisoidaan normaalin säilytys- ja poistopolun mukaisesti.
- Maksullisen WooCommerce-ilmoittautumisen peruutus, hyvitys ja
  moniosallistujatilauksen yksittäisen henkilön poisto käsitellään WooCommercen
  omalla tilaus-/hyvityspolulla, ei tästä toiminnosta.

### Järjestäjäilmoitus maksuttomasta ilmoittautumisesta (#638)

Samalla lähetyksellä tapahtuman järjestäjille menee oma tekstimuotoinen ilmoitus, jos tapahtuman `Järjestäjäilmoitukset`-laatikkoon on asetettu vastaanottajia. Käytössä on täsmälleen sama vastaanottajakenttä kuin maksullisten tapahtumien tilausilmoituksissa (`docs/woocommerce-event-registration.md`), joten järjestäjät hallitaan yhdestä paikasta tapahtuman muokkausnäkymässä.

- **Tyhjä kenttä tarkoittaa, ettei ilmoitusta lähetetä.** Varaosoitetta ei ole tarkoituksella, jotta osallistujan henkilötiedot eivät koskaan päädy osoitteeseen, jota kukaan ei ole valinnut tähän käyttöön. Sama sääntö on voimassa maksullisella polulla.
- Viesti sisältää tapahtuman perustiedot sekä ilmoittautujan nimen ja sähköpostiosoitteen. **Ruokarajoitteet, lisätieto ja lisävalinta jätetään tarkoituksella pois** — ne katsotaan ylläpidosta, jotta sähköpostilla liikkuu mahdollisimman vähän henkilötietoa.
- Viestin lopussa on kaksi linkkiä: yksittäisen ilmoittautumisen muokkausnäkymä ja `Tapahtumat > Osallistujat` oikealla tapahtumalla valittuna.
- Viesti sisältää myös ilmoittautumisyhteenvedon (#643), ks. alla.
- Viestin `Reply-To` on ilmoittautujan osoite, joten järjestäjä voi vastata suoraan ilmoittautujalle.
- Maksuttomalla polulla ei ole WooCommerce-tilauksen order note -lokia, joten onnistuneesta tai epäonnistuneesta lähetyksestä ei jää audit trailia. Jos ilmoituksia ei tule, tarkista ensin vastaanottajakenttä ja sen jälkeen palvelimen sähköpostinvälitys.
- Ilmoitus lähetetään yhtenä `wp_mail()`-kutsuna riippumatta vastaanottajien määrästä. Kuittisähköposti ja järjestäjäilmoitus ovat toisistaan riippumattomia: kumpikaan ei estä toista.

Muokkauslinkin osoite rakennetaan suoraan `post.php`-reitistä. Älä vaihda sitä
`get_edit_post_link()`-kutsuksi: anonyymin `admin_post_nopriv`-lähetyksen aikana
sen `edit_post`-tarkistus estää linkin saamisen. Kohdesivu tarkistaa oikeudet
normaalisti, kun järjestäjä avaa linkin.

### Ilmoittautumisyhteenveto järjestäjäilmoituksissa (#643)

Sekä maksuttoman lomakkeen että maksullisen tilauksen järjestäjäilmoitus sisältää
ilmoittautumishetken tilannekuvan, jotta järjestäjän ei tarvitse avata ylläpitoa
nähdäkseen kokonaistilanteen:

```
Ilmoittautumistilanne:
Tämän ilmoittautumisen henkilömäärä: 1
Ilmoittautuneita yhteensä: 12
Paikkoja jäljellä: 8
Ilmoittautuminen päättyy: 14.8.2026 (4 päivää jäljellä)
```

- **Ilmoittautuneita yhteensä** on maksuttomien ilmoittautumisten ja maksullisten
  tilausten ostettujen kappalemäärien summa. Perutut ilmoittautumiset sekä
  perutut, hyvitetyt ja epäonnistuneet tilaukset jätetään laskennasta pois, joten
  luku voi olla pienempi kuin `Tapahtumat > Osallistujat` -listan rivimäärä.
- Jos tapahtumassa kerätään **määrä** (esim. matkustajien määrä), jokainen
  ilmoittautuminen lasketaan tallennetulla määrällään. Muuten yksi
  ilmoittautuminen on yksi henkilö.
- **Paikkoja jäljellä** näkyy vain, jos tapahtumaan linkitetyssä
  WooCommerce-tuotteessa on varastonhallinta päällä. Maksuttomalla tapahtumalla
  ei ole linkitettyä tuotetta, joten rivi puuttuu.
- **Ilmoittautuminen päättyy** käyttää samaa määräpäivää kuin tapahtumasivu.
  Määräpäivä on viimeinen ilmoittautumispäivä, joten sinä päivänä rivillä lukee
  `(viimeinen ilmoittautumispäivä)`.
- Rivi jätetään kokonaan pois, jos arvoa ei voida selvittää. Yhteenvedossa ei
  koskaan esitetä arvausta.

Laskenta on tarkoituksella kevyt: se ei käytä `Tapahtumat > Osallistujat`
-näkymän täyttä osallistujahakua, koska se lataisi kaikki WooCommerce-tilaukset
kesken kassan tai tilauksen tilasiirtymän. Toteutus on moduulissa
`inc/event-registration-summary.php`.

Maksuttomat `event_registration`-ilmoittautumiset ovat mukana WordPressin Privacy Tools -viennissä ja poistopyynnössä sähköpostiosoitteen perusteella. Poistopyyntö anonymisoi ilmoittautumisen: nimi korvataan arvolla `Anonymisoitu osallistuja`, sähköposti, ruokarajoitteet, lisätiedot ja käsin lisätyn tietueen henkilötiedon lähde poistetaan, mutta tapahtumaviittaus, status ja koodatut lähde-/informointikentät säilytetään raportointia varten. Yksittäisen tapahtuman maksuttomat ilmoittautumiset voi anonymisoida myös adminissa kohdassa `Tapahtumat > Osallistujat`, kun tapahtuma on valittuna.

**Poiston onnistuminen ja sivutus (#768):** anonymisointi kirjoittaa merkinnän `_rytkoset_registration_anonymized_at` vasta, kun henkilötiedot on luettu takaisin ja todettu poistetuiksi. Muuten rivi jää seuraavalle ajolle. Poistopyyntö lukee rivit ID-järjestyksessä aina alusta, koska käsitellyt rivit eivät enää täsmää osoitteeseen. Jos rivejä ei voida käsitellä, ne ohitetaan saman kutsun aikana ja käsittely jatkuu seuraaviin riveihin, joten jokainen kesken jäävä kutsu poistaa vähintään yhden rivin ja pyyntö päättyy aina. Käsittelemättä jääneiden määrä ilmoitetaan viimeisessä kutsussa. Maksullisten tapahtumien osallistujatietojen poisto toimii samoin; se poistaa osoitteen jokaisesta osallistujarivistä, jossa osoite on tallennettuna, vaikka tilausrivit olisivat muuttuneet.

#### Neutraali `post_name` (#748)

WordPress johtaa julkaistun tietueen `post_name`-kentän otsikosta, ja
ilmoittautumisen otsikko alkaa osallistujan nimellä. Siksi:

- Julkinen lomake luo tietueen neutraalilla tunnisteella
  `ilmoittautuminen-<satunnaisosa>`.
- Otsikon kirjoittaa yksi apufunktio,
  `rytkoset_theme_sync_event_registration_title()`. Tallennus, tilan vaihto ja
  anonymisointi käyttävät sitä, ja se vaihtaa nimestä johdetun tunnisteen muotoon
  `ilmoittautuminen-<ID>` sekä poistaa ytimen tallentamat `_wp_old_slug`- ja
  `_wp_desired_post_slug`-metat.
- Vanhat rivit korjaa kertaluonteinen `rytkoset_theme_cleanup_event_registration_slugs()`,
  joka ajetaan ensimmäisellä hallintasivun latauksella päivityksen jälkeen
  (`admin_init`, valmis-merkintä optiossa `rytkoset_event_registration_slug_cleanup`).
  Se koskee myös roskakorissa olevia ja jo anonymisoituja rivejä.

Tarkistus tietokannasta:

```sql
SELECT ID, post_title, post_name FROM wp_posts
WHERE post_type = 'event_registration' AND post_name NOT LIKE 'ilmoittautuminen-%';
```

Tuloksen pitää olla tyhjä luonnoksia (`auto-draft`, tyhjä `post_name`) lukuun ottamatta.

### Tapahtumakohtainen palautekysely (#666)

Tapahtuman jälkeen ylläpitäjä voi pyytää lyhyen, anonyymin palautteen
osallistujilta. Kokonaisuus on kuvattu tarkemmin tiedostossa
[event-feedback.md](event-feedback.md); tiivistelmä:

- Tapahtuman `Palautekysely`-laatikossa valitaan **Ei palautekyselyä**
  (oletus), **Lähetä käsin** tai **Lähetä automaattisesti**, sekä valinnainen
  määräpäivä ja johdantoteksti. Automaattitila vaatii tapahtumapäivän
  jälkeisen lähetysajan.
- Julkinen lomake (`/palaute/{tapahtuma-id}/`) avautuu vasta tapahtumapäivän
  jälkeen ja pysyy avoinna kunnes mahdollinen määräpäivä ohittuu. Lomakkeessa
  on yksi pakollinen 1–5-arvio ja kolme valinnaista, pituusrajattua
  tekstikysymystä. Vastaus on täysin anonyymi eikä sitä kytketä
  ilmoittautumiseen, tilaukseen, käyttäjään tai sähköpostiin.
- Palautepyyntö lähtee nykyisen `Tapahtumat > Viestintä` -lähetysjonon kautta
  (sama 18 viestiä / rullaava 60 min -raja), samalle aktiiviselle
  vastaanottajajoukolle kuin muukin tapahtumaviestintä
  (`rytkoset_theme_filter_active_event_participants()`, #665). Viestiin voi
  lisätä `{palautelinkki}`-placeholderin.
- `Tapahtumat > Palaute` näyttää tapahtumakohtaisen vastausmäärän,
  keskiarvon ja vapaatekstivastaukset `edit_others_event_registrations`
  -oikeudella.
- Valinnainen rasti **"Ilmoita järjestäjille uusista vastauksista"** (oletus
  pois) lähettää jokaisesta vastauksesta sähköpostin tapahtuman omille
  järjestäjäilmoitusten vastaanottajille (sama kenttä kuin muissakin
  tapahtuman järjestäjäilmoituksissa) — viesti sisältää arvion ja täytetyt
  vapaatekstit, ei osallistujan tietoja, koska niitä ei tallenneta.

### Automaattinen 12 kuukauden anonymisointi (#580)

Tietosuojaseloste lupaa, että tapahtumailmoittautumisten tiedot poistetaan tai anonymisoidaan viimeistään 12 kuukauden kuluttua tapahtumasta. Lupaus toteutetaan automaattisesti ilman ylläpitäjän muistinvaraista rutiinia päivittäisellä WP-Cron-ajolla (`inc/event-registration-anonymization.php`).

`rytkoset_theme_event_registration_anonymization`-ajo ajastetaan `init`-
koukussa ja poistetaan `switch_theme`-koukussa. Kelvoton vertailuaika tai
päivämäärä ei oikeuta anonymisointiin; jo käsitellyt rivit rajataan pois
`_rytkoset_registration_anonymized_at NOT EXISTS` -metaehdolla.

- Ajo käy läpi maksuttomat `event_registration`-tietueet, joita ei ole vielä anonymisoitu, ja anonymisoi ne samalla #250:n polulla (`rytkoset_theme_anonymize_event_registration()`), kun tapahtumapäivästä on kulunut yli 12 kuukautta. Kynnys lasketaan tapahtumapäivän lopusta, ja se on säädettävissä suodattimella `rytkoset_theme_event_registration_anonymization_months` (oletus 12).
- Rivi saa anonymisointimerkinnän vain, kun sen henkilötiedot on todettu poistetuiksi (#768). Epäonnistunut rivi yritetään uudelleen seuraavassa päivittäisessä ajossa.
- Ajo on **idempotentti**: jo anonymisoidut rivit ohitetaan (niillä on `_rytkoset_registration_anonymized_at`), joten uudelleenajo ei kosketa niitä eikä riko tai toista rekisteröidyn pyynnöstä tehtyä anonymisointia. Manuaalinen työkalu ja Privacy Tools -polut toimivat ennallaan.
- Ajon tulos kirjataan kevyesti optioon `rytkoset_event_registration_anonymization` (aikaleima, viimeisimmän ajon määrä, kumulatiivinen määrä ja päivämäärää vailla olevien tapahtumien ID:t) — **ei koskaan henkilötietoja**.
- Jos tapahtumalta puuttuu kelvollinen päivämäärä, sen ilmoittautumisia ei voida anonymisoida ajastetusti. Ne ohitetaan ja tapahtumat raportoidaan ylläpitäjälle admin-ilmoituksella (`edit_others_event_registrations`), jossa on linkit tapahtumien muokkaukseen päivämäärän lisäämistä varten.
- Jos ilmoittautumisen tapahtumaviittaus puuttuu tai tapahtuma on poistettu pysyvästi, ilmoittautuminen anonymisoidaan seuraavassa ajossa heti. Tapahtumaa ei silloin enää ole perusteluna henkilötietojen säilyttämiselle. Sama anonymisointiaikaleima tekee myös tämän polun idempotentiksi.
- Ajo ei koske WooCommerce-tilauksia (kirjanpitolain säilytysvelvoite; WooCommerce-puolen GDPR-työ on eri tiketti).

Ilmoittautumiset kulkevat WooCommercen kautta silloin, kun tapahtumaan on linkitetty maksutuote:

1. ylläpitäjä luo WooCommerce-tuotteen
2. ylläpitäjä linkittää tuotteen tapahtumaan `Maksutuote`-kentällä
3. tapahtumasivulle tulee `Ilmoittaudu ja maksa` -painike
4. käyttäjä siirtyy WooCommerce-tuotesivulle ja ostaa tuotteen
5. ilmoittautumistiedot tallentuvat WooCommerce-tilaukselle

Maksullisen tapahtuman ilmoittautumisen määräpäivä luetaan linkitetyltä WooCommerce-tuotteelta, kun tuotteella on tapahtumailmoittautumisen oma deadline-logiikka. Tapahtumaan ei tallenneta samaa deadlinea erikseen, jotta tuotteen ostettavuus ja tapahtumasivun viesti eivät eriydy.

Maksullisen tapahtuman järjestäjäilmoitukset lähetetään tapahtumalle asetetuille vastaanottajille, kun linkitetyn maksutuotteen tilaus saavuttaa tilan `on-hold`, `processing` tai `completed`. Ilmoitus lähetetään vain kerran per tapahtuma per tilaus. Jos vastaanottajia ei ole asetettu, sähköpostia ei lähetetä ja tilaukselle kirjataan private order note.

Tapahtuman ja WooCommerce-tuotteen välinen linkitys on dokumentoitu tarkemmin tiedostossa `docs/woocommerce-event-product-link.md`.

### Event Organizer -rooli

Tapahtumien käytännön hallintaa varten sivustolla on rajattu `Event Organizer` -rooli.

Rooli saa:

- luoda, muokata, julkaista ja poistaa tapahtumia
- hallita kaikkia ilmaisten tapahtumien ilmoittautumisia kohdassa `Tapahtumat > Ilmoittautumiset`
- muuttaa ilmoittautumisen tilaa, esimerkiksi `pending`, `confirmed` tai `cancelled`
- lisätä tapahtuman artikkelikuvan mediakirjastosta
- linkittää tapahtumaan olemassa olevan ilmoittautumistuotteen eli tuotteen, jonka ylläpitäjä on merkinnyt tapahtumailmoittautumiseen (#745)
- määrittää tapahtumakohtaiset järjestäjäilmoitusten vastaanottajat
- tarkastella ja viedä osallistujia CSV-tiedostoon
- lisätä osallistujaviestit rajattuun lähetysjonoon

Rooli ei saa:

- hallita WooCommerce-tuotteita, tilauksia, maksutapoja tai asetuksia
- avata WooCommerce-hallintanäkymiä
- linkittää tapahtumaan muuta kaupan tuotetta (esimerkiksi jäsenmaksua) eikä vaihtaa tai poistaa ylläpitäjän asettamaa linkkiä tällaiseen tuotteeseen (#745)
- muuttaa sivuston yleisiä asetuksia, teeman asetuksia tai käyttäjärooleja

Tämä rooli on tarkoitettu tapahtumien järjestäjille, joille ei haluta antaa täysiä ylläpitäjän oikeuksia. Maksutuotteet luo ja ylläpitää edelleen varsinainen ylläpitäjä.

#### Event Organizer -lisäroolin antaminen profiilista

WordPressin tavallinen roolipudotusvalikko **korvaa** käyttäjän pääroolin, joten Event Organizer -oikeuksia ei voi antaa pudotusvalikosta menettämättä käyttäjän alkuperäistä roolia (esim. Päätoimittaja). Tätä varten käyttäjäprofiilissa on erillinen valinta, joka antaa Event Organizer -roolin **lisäroolina** pääroolia muuttamatta.

Antaminen:

1. Avaa **Käyttäjät → (käyttäjä) → Muokkaa**.
2. Etsi osio **Tapahtumien järjestäjä** ja rastita **Tapahtumien järjestäjä (Event Organizer)**.
3. Tallenna käyttäjä.

Valinnan näkee ja sitä voi muuttaa vain käyttäjä, jolla on oikeus vaihtaa käyttäjien rooleja (`promote_users`, käytännössä ylläpitäjä). Pelkkä käyttäjien muokkausoikeus (`edit_users`) ei riitä, koska WooCommerce antaa sen kauppapäällikölle asiakkaiden muokkaamista varten (#699). Rastin poisto poistaa vain Event Organizer -lisäroolin; käyttäjän muut roolit säilyvät.

Lisärooli tallennetaan `profile_update`-koukussa `WP_User::add_role()` /
`remove_role()` -metodeilla. Älä siirrä tallennusta
`edit_user_profile_update`-koukkuun: coren myöhempi roolipudotusvalikon
`set_role()` korvaisi juuri lisätyn roolin.

**Milloin mitäkin roolia käytetään:**

- **Pelkkä Päätoimittaja** (tai muu päärooli): sisällön- ja viestinnän hallinta, ei tapahtumaoikeuksia. Sopii hallituksen jäsenelle, joka ei järjestä tapahtumia.
- **Pelkkä Event Organizer**: vain tapahtumien ja ilmoittautumisten hallinta, ei muita sisältöoikeuksia. Sopii tapahtumavastaavalle, joka ei tarvitse muita oikeuksia.
- **Päätoimittaja + Event Organizer**: molemmat tehtävät samalla tilillä. Aseta päärooliksi Päätoimittaja roolipudotusvalikosta ja rastita lisäksi **Tapahtumien järjestäjä** -valinta.

Päätoimittaja-roolille **ei** anneta tapahtumaoikeuksia suoraan, koska kaikki päätoimittajat eivät järjestä tapahtumia. Rajattu lisärooli on ylläpidettävämpi.

### Maksullisen tapahtuman osallistujat

Tuotteen osallistujakentät, vapaaehtoinen kyllä/ei-valinta, määräpäivä, kapasiteetti ja järjestäjäilmoitukset: [maksullisen tapahtuman yleisohje](woocommerce-event-registration.md). Myös vanhat Tampere 2026 -tilaukset näkyvät yhteisessä **Tapahtumat → Osallistujat** -näkymässä. Vanha tapahtumakohtainen pikalinkkisivu poistettiin #194:ssa.

### Yleinen osallistujanäkymä

Kaikkien tapahtumien osallistujat näkee yhdistettynä näkymässä:

- `Tapahtumat > Osallistujat`

Näkymässä voi valita yksittäisen tapahtuman tai katsella kaikkien tapahtumien osallistujia kerralla. Näkymä yhdistää ilmaisten tapahtumien lomakeilmoittautumiset ja maksullisten tapahtumien WooCommerce-tilaukset (mukaan lukien Tampere 2026 -tilausten osallistujat). Suodatus statuksen mukaan on tuettu, ja näkymästä on CSV-vienti samoilla suodattimilla.

Tarkempi kuvaus on tiedostossa
[event-participants-admin.md](event-participants-admin.md). Saman valikon alta
löytyy myös `Tapahtumat > Viestintä`, jolla voi lisätä sähköpostiviestin valitun
tapahtuman osallistujille WP-Cron-lähetysjonoon; katso
[event-participants-messaging.md](event-participants-messaging.md). Jono
lähettää enintään 18 `wp_mail()`-yritystä rullaavan 60 minuutin aikana.

AcyMailingia ei käytetä #107:n kuittisähköposteihin eikä nykyiseen tapahtumaviestintään. #264:n ratkaisuna tapahtumaviestintä pysyy WordPressin `Tapahtumat > Viestintä` -näkymässä ja lähetysnopeus hallitaan kevyellä cron-jonolla.

### Mitä ylläpitäjä tekee ilmoittautumisille

1. Avaa `Tapahtumat > Osallistujat`.
2. Valitse tapahtuma dropdownista tai katso kaikki tapahtumat kerralla.
3. Suodata tarvittaessa statuksen mukaan.
4. Avaa osallistuja muokkauslinkistä, jos tietoja pitää tarkistaa tai statusta pitää muuttaa.

Jos tilaus perutaan tai hyvitetään, tarkista WooCommerce-tuotteen varastosaldo. Kapasiteetti perustuu WooCommercen varastoon, ei tapahtuman omaan laskuriin.

## Käyttöönoton muistilista

Kun uusi maksullinen tapahtuma otetaan käyttöön:

1. Luo tai tarkista tapahtuman WordPress-sivu kohdassa `Tapahtumat`.
2. Luo WooCommerce-tuote, jos ilmoittautuminen tai maksu tarvitaan.
3. Aseta tuotteelle hinta, varasto ja muut myyntiasetukset.
4. Linkitä tuote tapahtuman `Maksutuote`-kentässä.
5. Lisää tapahtuman `Järjestäjäilmoitukset`-kenttään vastaanottajat.
6. Testaa julkiselta tapahtumasivulta, että painike vie oikealle tuotteelle.
7. Testaa ostoskori ja kassa.
8. Tarkista, että ilmoittautumistiedot näkyvät WooCommerce-tilauksella ja mahdollisessa tapahtumakohtaisessa osallistujanäkymässä.
9. Tarkista, että tilaukselle kirjautuu järjestäjäilmoituksen private order note.

## Mitä on tehty

Tässä vaiheessa on toteutettu:

- `rytkoset_event`-sisältötyyppi
- `event_registration`-sisältötyyppi ilmaisten tapahtumien osallistujille
- maksuttoman tapahtuman julkinen ilmoittautumislomake
- maksuttoman tapahtuman ilmoittautumisen validointi ja frontend-tallennus
- maksuttoman tapahtumailmoittautumisen kuittisähköposti ilmoittautujalle
- maksuttoman tapahtumailmoittautumisen järjestäjäilmoitus tapahtuman vastuuhenkilöille
- tapahtuman yksittäinen sivupohja
- tapahtuma-arkisto, jossa on tulevat, menneet ja päivämäärättömät tapahtumat
- tapahtumapäivän metakenttä
- tapahtuman perustietojen metakentät
- tapahtuman maksutuotelinkitys yhteen WooCommerce-tuotteeseen
- julkinen `Ilmoittaudu ja maksa` -painike linkitetylle tuotteelle
- tapahtumalistan admin-sarake tapahtumapäivälle
- tapahtumapäivän mukaan järjestettävä admin-sarake
- Tampere 2026 -ilmoittautumisen WooCommerce-pohjainen MVP
- maksullisten tapahtumien tapahtumakohtaiset järjestäjäilmoitukset
- rajattu `Event Organizer` -rooli tapahtumien ja ilmoittautumisten hallintaan
- yhdistetty `Tapahtumat > Osallistujat` -näkymä ilmaisten ja maksullisten tapahtumien osallistujille
- osallistujanäkymän suodatettu CSV-vienti ja maksuttomien ilmoittautumisten anonymisointi
- tapahtumakohtaiset lisävalinta-, määrä- ja ruokavaliokentät maksuttomalle lomakkeelle
- `Tapahtumat > Viestintä` -lähetysjono tuntirajoineen ja koontilokeineen
- osallistujan käsin lisääminen ja osallistumisen peruminen/palauttaminen (#665)
- tapahtumakohtainen anonyymi palautekysely: asetukset, julkinen lomake, käsin/automaattinen jonotus ja `Tapahtumat > Palaute` -kooste (#666)

## Jätetään myöhempään vaiheeseen

Tässä vaiheessa ei toteuteta:

- erillistä osallistujien tietokantataulua
- osallistujien massatoimintoja tapahtumanäkymästä
- usean maksutuotteen linkitystä samaan tapahtumaan
- automaattista ostoskoriin lisäämistä tapahtumasivulta
- suoraa kassalle ohjausta tapahtumasivulta
- tapahtumakohtaista kapasiteettilogiikkaa WordPress-tapahtumalle
- tapahtumakohtaisia lippuja tai QR-koodeja
- toistuvia tapahtumia
- erillistä päättymispäivää
- karttalinkkiä tai karttaupotusta
- numeerista hintamallia tapahtuman metakenttiin
- automaattista WooCommerce-tuotteen luontia tai muuttamista tapahtumasta
- yleistä kysely-/lomakerakentajaa palautteelle; palautelomakkeen neljä kysymystä on kiinteä (#666)
- palautevastauksen henkilökohtaista seurantalinkkiä tai vastaajan tunnistamista (#666)
- palautteen tulosten CSV-/PDF-vientiä, visualisointeja tai AI-yhteenvetoa (#666)

## Saavutettavuus

Tapahtumaosio on testattu WCAG 2.1 AA -vaatimuksia vasten tiketissä #75. Seuraavat asiat on tarkistettu ja korjattu:

- Otsikkohierarkia (h1→h2, ei hyppyjä) ✓
- Section-alueet aria-labelledby-tunnisteilla ✓
- Kuvien alt-tekstit ✓
- Lomakekenttien eksplisiittiset label/for-parit ✓
- GDPR-checkboxin eksplisiittinen id/for-assosiaatio ja aria-required ✓
- Checkbox-elementin `:focus-visible`-tyyli ✓
- Tekstin muted-väri eksplisiittisenä muuttujana (`--color-text-mute`) opacity-hämärryksen sijaan ✓
- Redirect-URL sisältää fragmenttiankurin (`#element-id`) — selain skrollaa automaattisesti lomakkeelle tai vahvistusosioon ✓
- `prefers-reduced-motion` -media query koko teemalle ✓

Lomakkeen palvelinpuolen virheviestit ovat yleisiä ilmoituksia lomakkeen yläpuolella (`role="alert"`). HTML5 native validation hoitaa kenttäkohtaiset virheet ennen lähetystä.

## Osallistujien sähköpostiosoitteet (#676, #685)

Tapahtuman **Ilmoittautumisen lisävalinta** -metaboksin **Kysy osallistujien sähköpostiosoitteet** on oletuksena pois päältä. Maksuttomassa lomakkeessa valinta lisää vapaaehtoisen muiden osallistujien osoitetekstialueen, yksi osoite per rivi. Maksullisessa tapahtumassa se lisää osallistujakohtaiset vapaaehtoiset sähköpostikentät kassalle, kun tapahtumaan on linkitetty osallistujatietoja keräävä WooCommerce-tuote (#685). Sama tuote kannattaa varata yhdelle tapahtumalle; jos tuote on linkitetty useaan tapahtumaan, kaikkien näiden tapahtumien pitää sallia osoitteiden keruu, jotta kentät näkyvät.

Osoitteen saa antaa vain henkilön luvalla. Sitä käytetään vain tapahtumaviestintään ja palautepyyntöön. Määräkentän kanssa raja on henkilömäärä miinus yksi (ilmoittaja lasketaan mukaan); ilman määräkenttää oletusraja on 9, suodatin `rytkoset_theme_event_registration_max_additional_emails`. Syötteen tekninen pituusraja on 10 000 tavua. Virheellinen osoite tai ylitys palauttaa lomakkeelle virheen ennen tallennusta; kentät täytetään uudelleen nykyisen PRG-käytännön mukaisesti. Tyhjä kenttä sallitaan, oma osoite ja kirjainkoosta riippumattomat kaksoiskappaleet poistetaan.

Osoitteet tallennetaan taulukkona metaan `_rytkoset_registration_additional_emails`. Ne näkyvät ilmoittautumisen ylläpitonäkymässä lukutietona ja osallistujien CSV-viennissä. Ne eivät luo osallistujarivejä, muuta henkilömäärää tai ilmoittautumisen duplikaattitarkistusta, eivätkä saa ilmoittautumiskuittia tai uutiskirjetilausta. Keruun poistaminen käytöstä piilottaa kentän uusilta ilmoittautumisilta; jo kerätyt osoitteet säilyvät viestinnässä ilmoittautumisen tilan mukaisesti.

Kehittäjälle: yhteisen keruuvalinnan meta on
`_rytkoset_event_collect_participant_emails`. Lue maksuttoman ilmoittautumisen
lisäosoitteet `rytkoset_theme_get_event_registration_additional_emails()`-
apufunktiolla, älä skalaarisella metakenttien lukijalla.

Ennen tuotantokäyttöä vahvista käsittelyperuste ja informointiteksti tietosuojasta vastaavan kanssa ja päivitä julkinen tietosuojaseloste. Lisäosoitteen poisto onnistuu WordPressin henkilötietojen poistotyökalulla.

### #676:n paikallinen varmennus (19.9.2026)

WordPress / PHP 8.3.31: lomakkeen virheellinen syöte, onnistunut tallennus ja tyhjä vapaaehtoinen kenttä tarkistettu selaimella. Mobiili 390 px, vaalea ja tumma teema, näkyvä fokus ja virhekentän `aria-invalid` ilman vaakavieritystä. Ylläpidon lisäosoitetieto ja CSV:n monirivinen osoitesarake tarkistettu. Tapahtumaviesti ja palautepyyntö käsiteltiin lähetysjonon kautta ulkoinen sähköpostilähetys estettynä. Oikealla tietokannalla tarkistettu vastaanottajien deduplikointi, lisäosallistujan rajattu vienti/poisto, peruminen ja anonymisointi. Testiaineisto poistettu. `dev.rytkoset.net`-varmennus ja oikea sähköpostitoimitus jäävät julkaisuun liittyvään testiin.
