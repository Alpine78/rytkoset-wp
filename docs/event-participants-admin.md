# Tapahtumakohtainen osallistujalista adminissa

Maksullisen tapahtuman osallistujan oma vapaaehtoinen sähköpostiosoite näkyy osallistujarivillä nimen alla ja CSV-viennin Sähköposti-sarakkeessa. Jos osoitetta ei annettu, ylläpito näyttää ostajan osoitteen tilaaja-merkinnällä. Vanhoja tilauksia ei tarvitse täydentää.

#642:n yleiskäyttöiset maksulliset tapahtumat käyttävät samaa osallistujalistaa ja CSV-vientiä. Tuotteen osallistujakytkin, määräpäivä ja rajat on kuvattu [maksullisen tapahtuman ohjeessa](woocommerce-event-registration.md). Uusien tilausten osallistujarivit säilyvät myös tuotteen keruun myöhemmän poiskytkennän jälkeen. Eri tapahtumien tuotteita sisältävästä tilauksesta näytetään kullekin tapahtumalle vain siihen kuuluvat osallistujat.

Tämä dokumentti kuvaa tikettien `#72` (näkymä), `#73` (CSV-vienti) ja `#665`
(osallistujan käsin lisääminen ja peruminen) toteutukset.

## Tavoite

Ylläpitäjä ja tapahtumajärjestäjä näkevät kaikki tapahtuman osallistujat yhdestä admin-näkymästä riippumatta siitä, onko kyseessä ilmainen tapahtuma (lomakepohjainen ilmoittautuminen) vai maksullinen tapahtuma (WooCommerce-tilaus).

## Sijainti

`Tapahtumat > Osallistujat`

## Mitä näkymä näyttää

### Tapahtumavalitsin

Sivun yläosassa on dropdown-valitsin, josta voi valita yksittäisen tapahtuman tai nähdä kaikkien tapahtumien osallistujat kerralla. Tapahtumat on järjestetty tapahtumapäivän mukaan lähimmästä tulevasta vanhimpaan menneeseen, ja päivämäärättömät tapahtumat ovat listan lopussa.

Oletuksena valittu: `Kaikki tapahtumat`.

### Lisää osallistuja

Sivun otsikon vieressä on **Lisää osallistuja** -painike. Se avaa vakiomuotoisen
`Lisää uusi ilmoittautuminen` -näkymän. Kun tapahtumavalitsimesta on valittu
yksittäinen tapahtuma, tapahtuma esivalitaan (`?rytkoset_event_id=<id>`), jolloin
tapahtumakohtaiset lisävalinta- ja määräkentät näkyvät heti ilman kaksivaiheista
tallennusta.

Näkymä on tarkoitettu sivuston ulkopuolella (puhelimitse, sähköpostitse,
järjestäjän kautta) ilmoittautuneen lisäämiseen. Se ei luo WooCommerce-tilausta
eikä uutta osallistujarekisteriä, eikä tallennus lähetä automaattista kuittia tai
järjestäjäilmoitusta. Kentät on kuvattu [events.md](events.md):n kohdassa
"Osallistujan käsin lisääminen".

### Statussuodatin

Näkymässä voi suodattaa osallistujia statuksen perusteella:

- Kaikki tilat
- Odottaa vahvistusta (`pending`)
- Vahvistettu (`confirmed`)
- Peruutettu (`cancelled`)
- Maksettu (WooCommerce-tilaus)

### Yhteenveto

Suodattimien alla on **Yhteenveto**-laatikko (#695). Sen kortit näyttävät:

- osallistujien kokonaismäärän eriteltynä maksullisiin ja maksuttomiin
- määrän kustakin näkyvästä tilasta (esimerkiksi Valmistunut, Odottaa maksua, Peruttu). Tilanimet ovat samat kuin taulukossa. WooCommercen tilojen Käsittelyssä ja Valmistunut yhdistäminen yhdeksi "Maksettu"-tilaksi odottaa hallituksen päätöstä.
- ruokavaliotietojen määrän pitopalvelua varten (rivit, joilla ruokavaliokenttä on täytetty)

Kun valitulla tapahtumalla on tapahtumakohtainen lisävalinta, laatikossa on
lisäksi valinnan otsikolla nimetty yhteenveto. Peruutetut ilmoittautumiset
ohitetaan. Jos määräkenttä on käytössä, yhteenveto laskee tallennetut määrät;
muuten se laskee ilmoittautumiset.

Laatikon painikkeet: **Lähetä viesti näille osallistujille** avaa `Tapahtumat > Viestintä` -sivun samalla tapahtuma- ja tilarajauksella, ja **Vie CSV** lataa listan.

### Taulukko

Taulukossa on kuusi perussaraketta (#695). Puhelinnumero ei näy taulukossa, mutta se on CSV-viennissä ja ilmoittautumisen tai tilauksen muokkausnäkymässä. Tyhjä solu jätetään tyhjäksi.

| Sarake | Selite |
| --- | --- |
| Nimi | Osallistujan nimi. Alla osallistujan oma sähköposti, jos se on tallennettu (maksuttomassa ilmoittautumisessa tai maksullisen tapahtuman vapaaehtoisessa osallistujakohtaisessa kentässä); muuten tilaajan sähköposti merkinnällä "(tilaaja)". Nimen alla ovat aina näkyvät rivitoiminnot: **Avaa tilaus #N** (maksullinen) tai **Muokkaa** (maksuton) sekä maksuttomilla riveillä **Peru osallistuminen** / **Palauta ilmoittautuminen** |
| Tapahtuma | Tapahtuman nimi linkkinä (vain "Kaikki tapahtumat" -näkymässä) |
| Tapahtumakohtainen lisävalinta | Näkyy vain, kun yksittäiselle tapahtumalle on määritetty lisävalinta; otsikkona käytetään tapahtuman kenttäotsikkoa |
| Tapahtumakohtainen määrä | Näkyy vain, kun yksittäiselle tapahtumalle on määritetty määräkenttä; otsikkona käytetään tapahtuman kenttäotsikkoa |
| Tyyppi | Tapahtumatuotteen variaatiosta tuleva osallistujatyyppi, esimerkiksi `Aikuinen` tai `Lapsi 3-12 vuotta` |
| Lisävalinta | Maksullisen tapahtuman tilaushetken kysymys ja vastaus, esimerkiksi `Yhteinen illallinen: Kyllä` |
| Ruokavalio / huomiot | Ruokarajoitteet, allergiat ja lisätiedot |
| Tila | Tilamerkki ja sen alla lähde: `Verkkolomake` tai `Käsin lisätty` maksuttomille, `Maksullinen` WooCommerce-riveille. Lähde ilman tallennettua metaa (ennen `#665` luodut rivit) näytetään muodossa `Verkkolomake`. Tilamerkin väri ja muoto tukevat tekstiä: vihreä pallo = vahvistettu tai maksettu (Valmistunut, Käsittelyssä), keltainen rengas = odottaa, punainen neliö = maksu epäonnistui, harmaa pallo = peruttu tai hyvitetty |
| Ilmoittautunut | Ilmoittautumisen tai tilauksen luontipäivä |

Alle 782 px:n näytöllä rivit näkyvät kortteina, joissa jokaisen tiedon edessä on sarakkeen nimi. Otsakerivi piilotetaan silloin vain visuaalisesti, ja taulukon ARIA-roolit säilyttävät ruudunlukijalle sarakeotsakkeet. Suodattimet näkyvät myös mobiilissa.

Jos tapahtumalla ei ole yhtään osallistujaa valituilla suodattimilla, taulukko näyttää "Ei osallistujia valitulla suodatuksella".

### Osallistumisen peruminen ja palauttaminen

`event_registration`-riveillä (sekä verkkolomake- että käsin lisätyt) on
nimen alla vahvistusta vaativa rivitoiminto:

- **Peru osallistuminen** vaihtaa tilaksi `cancelled` (**Peruttu**). Tietuetta ei
  poisteta eikä siirretä roskakoriin, joten muutos on korjattavissa ja
  ilmoittautumishistoria säilyy.
- **Palauta ilmoittautuminen** näkyy `cancelled`-riveillä ja vaihtaa tilan
  takaisin `confirmed`-arvoon (**Vahvistettu**).

Peruttu henkilö poistuu aktiivisesta osallistujamäärän yhteenvedosta,
tapahtumaviestien vastaanottajista ja tulevan palautepyynnön kohderyhmästä.
Hänet löytää edelleen **Peruttu**-suodattimella. Peruminen ei ole
tietosuoja-asetuksen mukainen poistopyyntö; henkilötiedot anonymisoidaan
normaalin säilytys- ja poistopolun mukaisesti.

Toiminto vaatii `edit_others_event_registrations`-oikeuden, oman noncen ja
selainvahvistuksen. Maksullisten WooCommerce-ilmoittautumisten peruutus,
hyvitys ja moniosallistujatilauksen yksittäisen henkilön poisto käsitellään
WooCommercen omalla tilaus-/hyvityspolulla, eikä niitä tehdä tästä
toiminnosta.

### CSV-vienti

Suodattimien vieressä on **Vie CSV** -painike, joka lataa osallistujat CSV-tiedostona. Vienti kunnioittaa nykyisiä suodattimia: jos tapahtuma- tai statussuodatin on käytössä, vientiin tulee vain niitä vastaavat rivit. Tiedoston nimi sisältää tapahtuman slugin (tai `kaikki-tapahtumat`) ja mahdollisen statussuodatimen.

Tiedosto on UTF-8-koodattu BOM-merkillä, joten Excel ja LibreOffice tunnistavat ääkköset suoraan. Erottimena on puolipiste (`;`), joka soveltuu suomalaiseen Excel-asetukseen.

Kaavamerkillä (`=`, `+`, `-`, `@`) alkavat solut neutraloidaan heittomerkillä, ja rivit kirjoitetaan RFC 4180 -lainauksella ilman PHP:n kenoviivaescapea (#718), jottei osallistujan itse kirjoittama kenoviiva ja lainausmerkki voi hajottaa solua useaksi sarakkeeksi ja ohittaa neutralointia.

Sarakkeet:

| Sarake | Sisältö |
| --- | --- |
| Tapahtuma | Tapahtuman otsikko |
| Nimi | Osallistujan nimi |
| Osallistujatyyppi | Osallistujakenttiä käyttävillä tapahtumilla tuotteen variaatio |
| Maksullisen tapahtuman lisävalinta | Kysymys ja `Kyllä`/`Ei`; vanhoilla osallistujilla `Perjantain buffet: Kyllä/Ei`. Tyhjä ilman lisävalintaa |
| Sähköposti | Osallistujan sähköposti |
| Puhelin | Puhelinnumero |
| Ruokavalio / huomiot | Ruokarajoitteet ja lisätiedot yhdistettynä |
| Lähde | `Verkkolomake` / `Käsin lisätty` / `Maksullinen` |
| Status | Luettava tilaselite |
| Ilmoittautunut | Ilmoittautumispäivä |
| Yhteyshenkilö | Tilaajan nimi (maksullisissa) |
| Yhteyshenkilön sähköposti | Tilaajan sähköposti (maksullisissa) |
| Tilausnumero | WooCommerce-tilausnumero (maksullisissa) |

Kun vienti on rajattu yksittäiseen tapahtumaan, CSV:n loppuun lisätään
tapahtuman asetusten mukaan lisävalinta- ja/tai määräsarake samoilla otsikoilla
kuin admin-taulukossa. `Kaikki tapahtumat` -viennissä näitä dynaamisia
sarakkeita ei lisätä, koska tapahtumien kenttäotsikot voivat poiketa toisistaan.

### GDPR-anonymisointi

Kun yksittäinen tapahtuma on valittuna, sivulla näkyy **GDPR: maksuttomien ilmoittautumisten anonymisointi** -toiminto. Se anonymisoi valitun tapahtuman maksuttomat `event_registration`-ilmoittautumiset kaikista statuksista (`pending`, `confirmed`, `cancelled`).

Anonymisointi poistaa osallistujan nimen, sähköpostiosoitteen, ruokarajoitteet ja lisätiedot. Ilmoittautumisrivi, tapahtumaviittaus ja status säilyvät raportointia varten. Toiminto vaatii erillisen checkbox-vahvistuksen ja nonce-tarkistuksen.

Toiminto ei koske WooCommerce-tilauksia, Tampere 2026 -osallistujakenttiä tai maksullisten tapahtumien tilaajatietoja.

## Lähteet ja normalisointi

Näkymä yhdistää kaksi eri lähdettä yhtenäiseen rivi­rakenteeseen:

### Maksuttomat ilmoittautumiset

Lähde: `event_registration` -sisältötyyppi. Meta-avain `_rytkoset_registration_event_id` kytkee ilmoittautumisen tapahtumaan. Status tulee meta-avaimesta `_rytkoset_registration_status`.

### Maksulliset ilmoittautumiset

Lähde: WooCommerce-tilaukset, joissa on tapahtuman meta-avaimeen `_rytkoset_event_product_id` tallennettu tuote. Status seuraa tilauksen WooCommerce-statusta.

- **Osallistujakenttiä käyttävät tuotteet** (myös vanha Tampere-tuote): kassakentistä puretaan jokainen osallistuja omaksi riviksi. Osallistujatyyppi ja lisävalinnan kysymys luetaan tilausriviltä; vanhojen tilausten tuote- ja buffet-tunnistus säilyy.
- **Tuotteet ilman osallistujakenttiä**: yksi rivi per tilaus, tiedot tilauksen laskutustiedoista.

### Yhtenäinen rivirakenne

```
name          – osallistujan nimi
choice        – maksuttoman ilmoittautumisen tapahtumakohtainen lisävalinta
quantity      – maksuttoman ilmoittautumisen tapahtumakohtainen määrä
participant_type – tapahtumatuotteen osallistujatyyppi
friday_buffet – vanhoilla osallistujilla true/false; uusilla yleiskäyttöisillä tapahtumilla null
paid_choice_label – maksullisen osallistujan tilaushetken kysymys (vanhalla tuotteella Perjantain buffet)
paid_choice   – maksullisen osallistujan true/false tai null ilman kysymystä
email         – sähköposti
phone         – puhelinnumero
diet          – ruokarajoitteet
notes         – lisätiedot
status        – pending / confirmed / cancelled / processing / completed / ...
status_label  – luettava tilaselite
source        – "free" tai "paid" (maksuton/maksullinen -haaran erottelu)
origin        – "web_form" / "manual" (maksuton) tai "paid"
origin_label  – näkyvä lähde: "Verkkolomake" / "Käsin lisätty" / "Maksullinen"
registration_id – event_registration-postin ID (0 maksullisilla riveillä)
created       – Unix-aikaleima
contact_name  – tilaajan nimi (maksullisessa)
contact_email – tilaajan sähköposti (maksullisessa)
edit_url      – suoralinkki adminiin
order_id      – WooCommerce-tilauksen ID (maksullisessa)
order_number  – WooCommerce-tilausnumero (maksullisessa)
order_status  – WooCommerce-tilauksen status (maksullisessa; "" maksuttomilla)
event_id      – tapahtuman post ID
event_title   – tapahtuman otsikko
```

Tämä rakenne on käytössä myös CSV-viennissä.

## Oikeudet

Sivu ja CSV-vienti ovat näkyvissä käyttäjillä, joilla on `edit_others_event_registrations`-oikeus. Tämä kuuluu sekä `administrator`- että `event_organizer`-roolille. Vienti tarkistaa oikeuden uudelleen `admin_post`-käsittelijässä ja vahvistaa nonce-merkin ennen tiedoston luontia.

## Tekninen toteutus

Toteutus on tiedostossa `wp-content/themes/rytkoset-theme/inc/event-participants-admin.php`.

Osallistujalista, CSV-vienti ja tapahtumaviestintä rajaavat WooCommerce-tilausten haun tapahtuman tuotteeseen. Tilaustunnisteet haetaan tilausriveiltä tuotteen ja variaatioiden perusteella, minkä jälkeen WooCommerce hakee vastaavat tilaukset nykyisillä tilasuodattimilla. Haku toimii sekä HPOS- että perinteisellä tilaustallennuksella. Kaikki tapahtumat -valinnassa saman tuotteen tilaukset haetaan vain kerran sivupyynnössä.

Pääfunktiot:

- `rytkoset_theme_get_event_free_participants($event_id, $status_filter)` — hakee ilmaiset osallistujat ja normalisoi rivit
- `rytkoset_theme_get_event_paid_participants($event_id)` — hakee maksulliset osallistujat WooCommercesta
- `rytkoset_theme_get_event_participants($event_id, $status_filter)` — yhdistää molemmat lähteet
- `rytkoset_theme_get_all_events_participants($status_filter)` — kerää osallistujat kaikista tapahtumista
- `rytkoset_theme_register_event_participants_admin_page()` — rekisteröi adminisivun
- `rytkoset_theme_render_event_participants_admin_page()` — renderöi sivun
- `rytkoset_theme_get_event_participants_overview($rows)` — Yhteenveto-laatikon luvut: kokonaismäärä, maksulliset/maksuttomat, tilakohtaiset määrät ja ruokavaliotiedot (#695)
- `rytkoset_theme_get_event_participant_status_variant($row)` — tilamerkin värimuunnelma (`success` / `warning` / `error` / `neutral`) maksuttoman ilmoittautumisen tilasta tai tilauksen tilasta (#695)
- `rytkoset_theme_render_event_participants_export_form()` — renderöi CSV-vientipainikkeen
- `rytkoset_theme_export_event_participants_csv()` — `admin_post`-handleri, joka tuottaa CSV-tiedoston
- `rytkoset_theme_render_event_participants_anonymization_form()` — renderöi tapahtumakohtaisen anonymisointilomakkeen
- `rytkoset_theme_handle_event_free_registrations_anonymization()` — `admin_post`-handleri, joka anonymisoi valitun tapahtuman maksuttomat ilmoittautumiset
- `rytkoset_theme_get_event_participants_add_url()` / `rytkoset_theme_render_event_participants_add_button()` — "Lisää osallistuja" -painike ja sen kohde-URL (esivalittu tapahtuma)
- `rytkoset_theme_render_event_registration_cancel_action()` — nimen alla näkyvä Peru/Palauta-lomake yhdelle riville
- `rytkoset_theme_handle_event_registration_cancel_toggle()` — `admin_post`-handleri (`rytkoset_toggle_event_registration_status`), joka vaihtaa tilan `cancelled` ⇄ `confirmed`
- `rytkoset_theme_render_event_registration_toggle_notice()` — Peru/Palauta-toiminnon palaute
- `rytkoset_theme_get_event_feedback_inactive_order_statuses()` — WooCommerce-statukset (`cancelled` / `refunded` / `failed`), joita ei koskaan oteta viestinnän tai palautepyynnön vastaanottajiksi
- `rytkoset_theme_filter_active_event_participants()` — rajaa rivit aktiiviseen osallistujajoukkoon viestintää ja palautepyyntöä varten (perutut maksuttomat + perutut/hyvitetyt/epäonnistuneet tilaukset pois)

Tilanvaihdon (nimen sync mukaan lukien) tekee `event-registrations.php`:n
`rytkoset_theme_set_event_registration_status()`.

GDPR-exporter, eraser ja yhteinen anonymisointihelper ovat tiedostossa `wp-content/themes/rytkoset-theme/inc/event-registration-privacy.php`.

## Liittyvät toiminnot

- **Massaviestintä:** sähköpostin lähettäminen osallistujille on toteutettu erillisellä sivulla `Tapahtumat > Viestintä`. Katso [event-participants-messaging.md](event-participants-messaging.md).
- **Tampere 2026 -osallistujat:** näkyvät tällä sivulla osana yhtenäistä listaa, kun tapahtumasuodattimesta valitaan Tampere 2026 -tapahtuma. Vanha `WooCommerce > Tampere 2026 osallistujat` -pikalinkkisivu poistettiin tiketissä `#194`, koska sama tieto on saatavilla rajatuilla oikeuksilla (`edit_others_event_registrations`) tästä yhtenäisestä näkymästä.

## Rajaus tässä vaiheessa

- Ei muita massatoimintoja osallistujille tällä sivulla kuin maksuttomien ilmoittautumisten anonymisointi (viestintä on omalla sivullaan)
- Listanäkymästä voi perua ja palauttaa vain `event_registration`-osallistumisia (`cancelled` ⇄ `confirmed`); muut tilamuutokset tehdään `event_registration`-postilomakkeella
- Ei käsin luotua WooCommerce-tilausta tai maksumerkintää, ei osallistujien massatuontia
- Ei WooCommerce-maksun peruutusta, hyvitystä tai moniosallistujatilauksen yksittäisen henkilön peruutusta tästä näkymästä
- Ei WooCommerce-tilausten tai Tampere 2026 -osallistujakenttien anonymisointia tästä näkymästä
