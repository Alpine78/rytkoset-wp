# WooCommerce: peruskonfiguraatio

Tämä dokumentti kuvaa ensimmäisen WooCommerce-slicen paikallisessa Docker-ympäristössä.

## Tehty nyt

- WooCommercen perussivut tarkistettu ja roolit sidottu asetuksiin.
- Kaupan sivuksi asetettu olemassa oleva `Kauppa`-sivu.
- WooCommercen automaattisesti luoma erillinen `Shop`-sivu poistettu käytöstä asettamalla se luonnokseksi.
- Perussivut lokalisoitu suomeksi:
  - `Kauppa` -> `/kauppa/`
  - `Ostoskori` -> `/ostoskori/`
  - `Kassa` -> `/kassa/`
  - `Oma tili` -> `/oma-tili/`
- Kaupan perusasetukset varmistettu:
  - valuutta `EUR`
  - maa `FI`
- Kaupan osoitetiedot täydennetty wp-adminissa.
- Sähköpostin minimiasetukset varmistettu:
  - lähettäjän nimi `Rytkösten sukuseura`
  - lähettäjän osoite `ilkka@rytkoset.net`
- Ensimmäinen maksutapa otettu käyttöön:
  - `Tilisiirto`
- Tilisiirron pankkitiedot täydennetty wp-adminissa.
- Tuotekategoriat luotu:
  - `Sukulehdet`
  - `Sukukirjat`
  - `Muut tuotteet`

## Testattu nyt

- Etusivu vastaa ilman PHP-virhettä.
- WooCommercen cart Store API toimii.
- Ostoskoriin voitiin lisätä väliaikainen virtuaalituote smoke-testiä varten.
- `Kassa`-sivu vastaa HTTP 200.
- `Tilisiirto`-gateway on aktiivinen WooCommercen sisäisessä gateway-listassa.
- Väliaikainen smoke-testituote poistettiin testin jälkeen.

## Kaupan tuotekategorianavigaatio

Kaupan etusivulla ja tuotekategoria-arkistoissa näkyvä kategoriapalkki näyttää
`Kaikki`-linkin sekä vain kategoriat, joissa on vähintään yksi julkaistu ja
WooCommercen katalogissa näkyvä tuote. Pelkkä kategorian WordPress-termimäärä
ei ratkaise näkyvyyttä: kataloginäkyvyydeltään **Piilotettu** tai vain haussa
näkyvä tuote ei pidä kategoriaa mukana palkissa.

Jos tyhjän kategorian osoite avataan suoraan, sama palkki renderöidään ennen
WooCommercen tyhjän tuloksen ilmoitusta. `Kaikki`-linkistä pääsee takaisin
kaupan etusivulle. Kategoria palaa palkkiin automaattisesti, kun siihen kuuluu
jälleen julkaistu katalogissa näkyvä tuote. Teema tukee tässä sekä
WooCommercen tavallista arkistotemplatea että nykyisen teeman käyttämää
shortcode-yhteensopivuuspolkua.

## Jätetään seuraaviin tiketteihin

- Lasku maksutapana, jos se halutaan erillisenä vaihtoehtona.
- Tuotepohjat ja WooCommerce-layoutin sovitus teemaan.
- Oikeat tuotteet:
  - sukulehdet
  - sukukirjat
  - digitaaliset tuotteet
- Jäsenmaksutuotteet on dokumentoitu erikseen tiedostossa `docs/woocommerce-membership-products.md`.
- Digitaaliset tuotteet on dokumentoitu erikseen tiedostossa `docs/woocommerce-digital-products.md`.
- Maksullisen tapahtuman tuotteet, osallistujakentät, hallinta ja järjestäjäilmoitukset: `docs/woocommerce-event-registration.md`.
- Maksullisen tapahtuman osallistujat näkyvät yhteisessä `Tapahtumat > Osallistujat` -näkymässä; katso `docs/event-participants-admin.md`.
- Mollie-maksutapojen paikallinen testikäyttöönotto on dokumentoitu erikseen tiedostossa `docs/woocommerce-mollie-payments.md`.
- Mollien dev-live käyttöönotto ja hyväksymistestaus on dokumentoitu erikseen tiedostossa `docs/woocommerce-mollie-go-live.md`.
- Mollie MobilePay -käyttöönotto ja mahdolliset tilikohtaiset blockerit on dokumentoitu erikseen tiedostossa `docs/woocommerce-mollie-mobilepay.md`.
- Paytrailin kokeilujakson käyttöönotto, hyväksymistestaus ja Mollieen palaamisen turvarajat on dokumentoitu tiedostossa `docs/woocommerce-paytrail.md`.
- Fyysisten tuotteiden perustuki on dokumentoitu erikseen tiedostossa `docs/woocommerce-physical-products.md`.
- `Rytkösten sukulainen nro 9` -tuote on dokumentoitu erikseen tiedostossa `docs/woocommerce-rytkosten-sukulainen-product.md`.
- Kaupan, tapahtumien, albumien ja ostoskorin valikkorakenne on dokumentoitu erikseen tiedostossa `docs/menu-structure.md`.
- Checkoutin sisällöllinen ja saavutettava hienosäätö.
- Sähköpostien sisällön ja ulkoasun tarkempi viimeistely.
- Verot, painoperusteiset toimitukset ja muut tarkemmat myyntilogiikan asetukset.

## Tyhjän ostoskorin näkymä (#581)

Teema korvaa Cart-lohkon `woocommerce/empty-cart-block`-sisällön
`inc/woocommerce-empty-cart.php`-moduulissa. Näkymässä on kauppaan ohjaava hero,
`assets/images/home/home-kauppa-illustration.png`-kuvitus ja enintään neljä
julkaistua, katalogissa näkyvää ja ostettavaa tuotepoimintaa. Featured-tuotteet
ovat etusijalla, ja puuttuvat paikat täytetään uusimmilla tuotteilla.

Toissijainen linkki muodostetaan seuraavasta tulevasta julkaistusta
**maksullisesta** tapahtumasta `rytkoset_theme_get_next_upcoming_event_id( 'paid', true )`
-helperillä. Ostoskorin kutsu vaatii lisäksi, että tapahtumalla on linkitetystä
tuotteesta ratkaistava ilmoittautumisen määräaika eikä se ole mennyt umpeen.
Maksuttomia tapahtumia tai sulkeutuneita ilmoittautumisia ei nosteta ostoskorin
yhteydessä. Tapahtumapäivä lasketaan tulevaksi päivän loppuun asti. Jos sopivaa
maksullista ja ilmoittautumiseltaan avointa tapahtumaa ei ole, linkkiä ei
renderöidä. Täytetyn ostoskorin näkymään moduuli ei vaikuta.

## Suomenkieliset WooCommerce-loppuliitteet (#462)

WooCommerce tallentaa kassan ja Oma tili -sivun erityistoiminnot asetuksina.
Ne voi suomentaa kohdassa **WooCommerce -> Asetukset -> Lisäasetukset**.
Tallenna muutoksen jälkeen myös **Asetukset -> Osoiterakenne -> Tallenna
muutokset**, jotta rewrite-säännöt päivittyvät.

> **Huom. (#496):** tämä on ympäristökohtainen admin-asetus, ei koodia — se on
> tarkistettava/tallennettava erikseen sekä dev- että tuotantoympäristössä.
> Paikallisessa ympäristössä alla olevat arvot on todennettu käytössä oleviksi.
> Teeman koodi käyttää endpointteja aina avaimilla (`orders`, `edit-address`,
> …) `wc_get_account_endpoint_url()`-funktion kautta, joten julkisen
> loppuliitteen kieli ei vaikuta koodin toimintaan.

### Kassa

| Kenttä | Arvo |
|---|---|
| Maksa | `maksa-tilaus` |
| Tilaus vastaanotettu | `tilaus-vastaanotettu` |
| Lisää maksutapa | `lisaa-maksutapa` |
| Poista maksutapa | `poista-maksutapa` |
| Aseta oletusmaksutapa | `aseta-oletusmaksutapa` |

### Oma tili

| Kenttä | Arvo |
|---|---|
| Tilaukset | `tilaukset` |
| Tarkastele tilausta | `tarkastele-tilausta` |
| Lataukset | `lataukset` |
| Muokkaa tiliä | `tilin-tiedot` |
| Osoite | `osoitteet` |
| Maksutavat | `maksutavat` |
| Salasana unohtunut | `unohtunut-salasana` |
| Kirjaudu ulos | `kirjaudu-ulos` |

Lisäksi teema rekisteröi oman Oma tili -endpointin uutiskirjeen hallintaan:

| Endpoint-avain | Slug | Huomio |
|---|---|---|
| `rytkoset_newsletter` | `uutiskirje` | Teeman koodissa rekisteröity, ei WooCommercen admin-asetus. URL rakentuu `wc_get_account_endpoint_url()`-funktion kautta. |

## Sähköpostiosoitteen vahvistuskehote Tilaukset-sivulla (#649)

WooCommerce 11.0 lisäsi asiakkaan sähköpostiosoitteen vahvistustoiminnon
(`Automattic\WooCommerce\Internal\CustomerEmailVerification\VerificationController`).
Se näyttää **Oma tili -> Tilaukset** -näkymässä kirjautuneelle asiakkaalle
kehotteen vahvistaa sähköpostiosoitteensa, jotta aiemmin vieraana tehdyt
tilaukset voidaan yhdistää käyttäjätiliin. Kehote näkyy, kun vieraskassa on
käytössä eikä asiakkaan sähköpostia ole vielä vahvistettu.

Mukana toimitettu suomenkielinen käännöspaketti ei vielä sisällä toiminnon
tekstejä, joten ne näkyivät englanniksi. `inc/woocommerce-translations.php`
suomentaa kehotteen, painikkeen ja vahvistuksen jälkeiset ilmoitukset
`gettext`-suotimella muokkaamatta WooCommercen tiedostoja. Kun virallinen
käännös aikanaan kattaa nämä merkkijonot, moduuli voi jäädä paikalleen
(oma käännös vain voittaa) tai sen voi poistaa.

## Huomio

Paytrail otettiin käyttöön kokeilujaksolla (#530). Dev-kassalla on
14.7.2026 varmennettu näkyviksi Paytrailin maksutaparyhmät sekä erillinen
`Pankkisiirto, SEPA-maksu` -vaihtoehto. Maksujen, paluu-URL:ien, sähköpostien,
tilasiirtymien ja tuotannon asetusten hyväksymistestaus tehdään
[`woocommerce-paytrail.md`](woocommerce-paytrail.md)-ohjeen mukaan.

Mollien kolme käyttöönotto-ohjetta ovat lepääviä palautusohjeita. Mollie-koodia
ei poisteta, eikä lisäosaa deaktivoida ennen kuin avoimet Mollie-maksut ja
niiden webhook-päivitysten tarve on tarkistettu.

## Visma Payn testikäyttöönotto

Käytä devissä virallista [Visma Pay for WooCommerce](https://wordpress.org/plugins/visma-pay-payment-gateway/)
-lisäosaa ja Visman [testikauppiaan tiliä](https://www.vismapay.fi/tilaa-testitunnukset).
Lisäosa asennetaan erikseen WordPress-hallinnassa.

1. Tarkista devin WooCommerce-versio, kassalohko, HPOS-asetus ja nykyiset
   maksutavat. Kytke oikeita maksuja vastaanottavat maksutavat dev-kassalta
   pois tai vaihda ne testitilaan. Ohjaa testitilaukset ja jäsenyysviestit
   testivastaanottajille ja eristä jäsen- ja postituslistaintegraatiot.
   Sama tarkistus tehdään, jos devin tietokanta palautetaan tuotantokopiosta.
2. Asenna lisäosa kohdasta **Lisäosat → Lisää uusi** ja kirjaa asennettu
   versio. Avaa **WooCommerce → Asetukset → Maksut → Visma Pay**. Syötä
   testikauppiaan API-avain ja yksityinen avain suoraan asetuksiin. Käytä
   deville omaa tilausnumeron etuliitettä.
3. Aloita Visman maksusivulle ohjaavalla vaihtoehdolla. Poista
   maksutapojen upotus kassalle käytöstä ja tarkista muut asetukset
   ja saatavilla olevat maksutavat [Visman lisäosaohjeesta](https://www.vismapay.com/docs/web_payments/?page=plugins).
   Tarkista, että Visma Payn palvelinilmoitus pääsee HTTPS:n kautta
   WooCommerceen ja että kassa ja maksun paluu toimivat ilman välimuistia.

### Devin hyväksymistestaus

- Maksa synteettisillä ostajatiedoilla ainakin jäsenmaksu ja tavallinen
  tuote. Tarkista kassalohko, kieli, EUR ja näkyvä näppäimistökohdistus
  työpöydällä sekä mobiilissa, vaaleassa ja tummassa teemassa.
- Käytä [Visman testimaksutapoja](https://www.vismapay.com/docs/web_payments/?page=testing).
  Testaa onnistuminen, kortin hylkäys, pankkimaksun keskeytys ja
  **Oma tili → Tilaukset → Maksa / yritä uudelleen**.
- Tarkista maksun summa ja tilausnumero kauppiasportaalista sekä
  WooCommercen tila, kiitossivu ja tilausviestit. Varmista, että jäsenyys
  aktivoituu kerran vahvistetusta maksusta ja pysyy ennallaan, jos maksu
  hylätään tai keskeytetään.
- Varmista palvelinilmoitus myös ilman selaimen paluuta. Tarkista vielä
  tilaus ja sivuvaikutukset, kun samasta maksusta tulee sekä ilmoitus että
  selaimen paluu. Tarkista maksamattoman tilauksen aikakatkaisu sekä
  menettely, jos maksu vahvistuu vasta tilauksen peruunnuttua.
- Lisäosan versiossa 1.2.2 maksun palautus tehdään
  [Visma Payn kauppiasportaalissa](https://community.visma.com/t5/Visma-Pay-kayttovinkit/Verkkomaksun-hyvitys-ilmaisessa-perusversiossa/ta-p/430036).
  Tee testihyvitys siellä.
  Tarkista portaalin tila ja kirjaa vahvistettu hyvitys manuaaliseksi
  hyvitykseksi WooCommerceen. Tarkista myös, miten ylläpidon
  peruutus- ja hyvityspyyntö käsitellään tällä työnkululla.

Kirjaa tikettiin tulokset sekä WordPressin, WooCommercen ja lisäosan
versiot. Käytä tuloksissa testitilausten numeroita ja tiloja ilman avaimia
tai ostajatietoja.

### Tuotantoon siirtyminen

- Kun devin maksutestit on hyväksytty ja yhdistyksen Visma Pay -sopimus
  on voimassa, aktivoi Visma Connect ja hae tuotannon avainpari kauppiasportaalin
  **Alikauppiaat**-sivulta. Käytä devissä hyväksyttyä lisäosaversiota ja
  tuotannolle omaa tilausnumeron etuliitettä. Tallenna avaimet suoraan
  tuotannon WooCommerce-asetuksiin.
- Käytä julkaistujen [maksu- ja toimitusehtojen](maksu-ja-toimitusehdot.md)
  ja [tietosuojaselosteen](tietosuoja.md) päivityksessä versionoituja
  lähdekopioita. Julkaise tarkastusta varten **Maksutavat** ja
  **Maksupalvelutarjoaja** sekä [Visman materiaalipankin](https://www.vismapay.fi/materiaalipankki)
  banneri tai logot, jotka vastaavat kauppiastilille sovittuja maksutapoja.
  Säilytä Paytrailin maksuehto niin kauan kuin Paytrail näkyy kassalla.
- Varmista, että Visma on saanut tilitodistuksen. Kun kauppa on valmis
  tarkastettavaksi, ilmoita siitä Visma Payn asiakaspalveluun osoitteeseen
  helpdesk@vismapay.com tai puhelimitse 09 315 42 037. Visma avaa
  tilitykset sekä kortti- ja mobiilimaksut tarkastuksen jälkeen.
  Tarkista niiden tila portaalista ennen Paytrailin korvaamista.
  Katso [Visman ohje tilitysten aktivointiin](https://community.visma.com/t5/Visma-Pay-kayttovinkit/Tilitysten-aktivointi/ta-p/477405).
- Ota talteen kassan nykyiset asetukset ja tarkista avoimet
  Paytrail-maksut. Tee tuotannossa pieni vahvistusmaksu ja varmista tila
  sekä hyvitys ennen kuin suljet Paytrailin uusilta maksuilta. Päivitä
  tietosuojaseloste ja tarkista tukichatin FAQ vaihdon yhteydessä. Säilytä
  vanhojen maksujen tilapäivitykset ja hyvityspääsy sekä pidä sopimus
  voimassa niin kauan kuin Paytrailia tarvitaan.
- Jos vaihto pitää perua, palauta Paytrail kassalle ja sulje Visma Pay
  uusilta maksuilta. Säilytä pääsy jo aloitettujen Visma-maksujen
  käsittelyyn. Palauta asiakkaalle näkyvät maksutiedot vastaamaan
  kassaa.

## Oma tili -näkymän tekninen rakenne

`inc/woocommerce-my-account.php` ja `woocommerce/myaccount/navigation.php` /
`dashboard.php` muodostavat tilikortin, ikonivalikon ja tilausyhteenvedon.
Overridejen WooCommerce-koukut säilytetään. `assets/css/account.css` vaihtaa
sivupalkin valintariviksi enintään 768 px:n leveydessä; WooCommercen
clearfix-pseudoelementit on poistettava grid-säiliöistä.

- Avatar suosii Gravataria ja käyttää muuten nimikirjaimia; `show_avatars`
  huomioidaan. `rytkoset_theme_get_account_avatar_image_url()` tarkistaa
  kuvan `d=404` + `wp_remote_head` -pyynnöllä ja välimuistittaa tuloksen
  päiväksi `rytkoset_gravatar_<md5(email)>`-transienttiin. Sama kuva/alkukirjain
  on headerin tilivalikon fallbackissa. Gravatarin tietosuojakäsittely on
  kuvattu [tietosuoja.md](tietosuoja.md):ssä.
- Tilauskoosteet jättävät `checkout-draft`-tilaukset pois. Tilamerkit ryhmitellään
  `completed` → valmis, `processing`/`pending`/`on-hold` → odottava,
  `cancelled`/`failed` → peruttu; muut saavat neutraalin esityksen.
- Tilitietolomakkeen alussa näytetään vain luettava `user_login`, koska
  vanhan foorumitilin käyttäjätunnus voi poiketa näyttönimestä.
- Kirjautumaton ohjataan `wp-login.php`:hen alkuperäinen syvälinkki
  `redirect_to`-parametrina. `lost-password` ja `customer-logout` jätetään
  ohjauksen ulkopuolelle, jotta WooCommercen oma sähköpostilinkkipolku toimii.
  Poikkeuslista: `rytkoset_theme_account_login_redirect_excluded_endpoints`.

Jäsentietojen toimintalogiikka on [jasenyys.md](jasenyys.md):ssä ja Uutiskirje-
välilehti [newsletter.md](newsletter.md):ssä.

## Tulossa pian -sivupohja

`inc/coming-soon.php` valitsee `coming-soon_template`-suotimella teeman oman
`coming-soon.php`:n WooCommercen rekisteröimän lohkotemplaatin sijaan.
