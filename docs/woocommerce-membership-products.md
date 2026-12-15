# WooCommerce: jäsenmaksutuotteet

Tämä dokumentti kuvaa jäsenmaksutuotteiden nykytilan WooCommercessa.

## Tehty nyt

- Luotu kaksi WooCommerce-tuotetta:
  - `Jäsenmaksu toimintakaudelle 2026–2029 – henkilö`, 30 EUR
  - `Jäsenmaksu toimintakaudelle 2026–2029 – perhe`, 35 EUR
- Luotu yksi erillinen WooCommerce-tuote:
  - `Ainaisjäsenmaksu`, 100 EUR
- Molemmat tuotteet on toteutettu:
  - `Simple product`
  - `Virtual`
  - `Sold individually`
- `Ainaisjäsenmaksu` on toteutettu:
  - `Simple product`
  - `Virtual`
  - `Sold individually`
- Kaikki kolme jäsenmaksutuotetta on sijoitettu kategoriaan `Jäsenyys`.
- Tuotteille on lisätty selkeät nimet, hinnat ja kuvaukset.
- Toimintakauden jäsenmaksujen tuotekuvauksissa kerrotaan:
  - jäsenyys on voimassa sukukokousten välisen toimintakauden ajan
  - toimintakausi on `2026–2029`
  - jäsenen tai jäsenten nimet ja sähköpostiosoitteet syötetään kassan rakenteiseen **Jäsentiedot**-osioon
- Kassalle näytetään rakenteiset kentät jäsenten nimille ja sähköposteille, kun korissa on nimet vaativa jäsenmaksutuote (`_rytkoset_member_names_required = yes`):
  - yksityis- ja ainaisjäsenmaksu: yksi nimi + sähköposti (molemmat pakollisia)
  - perhejäsenmaksu (`annual_family`): useampi nimi + sähköposti -rivi; ensimmäinen rivi pakollinen, lisärivien sähköpostit valinnaisia
  - tiedot tallentuvat tilauksen tietoihin rakenteisessa muodossa ja voidaan kirjata jäsenrekisteriin

## Tekniset huomiot

- Jäsenmaksutuotteet merkitään omalla tuotemetadata-lipulla:
  - `_rytkoset_membership_product = yes`
- Jäsenmaksun tyyppi tallennetaan tuotemetadataan:
  - `_rytkoset_membership_type = annual_individual`
  - `_rytkoset_membership_type = annual_family`
  - `_rytkoset_membership_type = lifetime`
- Toimintakauden jäsenmaksujen jäsenkausi tallennetaan tuotemetadataan:
  - `_rytkoset_membership_period = 2026-2029`
- Toimintakauden henkilö-/perhejäsenmaksun voimassaolopäivä tallennetaan tuotemetadataan ISO-muodossa:
  - `_rytkoset_membership_expiry_date = 2029-08-30` nykyisillä kauden 2026–2029 tuotteilla
  - Asetetaan tuotteen **Jäsenyys voimassa asti** -kentästä. Automaattinen jäsenyyspäivitys (#302) käyttää tätä päivää käyttäjän jäsenyyden voimassaoloksi.
- Perhejäsenmaksu kopioi kauden ja päättymispäivän myös päätilin erillisiin
  `rytkoset_family_membership_period`- ja
  `rytkoset_family_membership_expires`-käyttäjämetoihin (#661). Siksi
  ainaisjäsenen oma `lifetime`-jäsenyys säilyy, vaikka hän ostaa määräaikaisen
  perhejäsenyyden.
- Rakenteisten jäsenkenttien näkyminen kassalla määräytyy tuotemetadata-lipulla:
  - `_rytkoset_member_names_required = yes`
- Lippu on käytössä sekä toimintakauden jäsenmaksuilla että ainaisjäsenmaksulla.
- Teema näyttää rakenteiset kentät silloin, kun korissa on nimet vaativa jäsenmaksutuote; kenttien käyttöä selittää niiden yläpuolelle injektoitu **Jäsentiedot**-osio-otsikko (ks. alla), ei erillinen ylätiedote — aiempi erillinen kassaohje-banneri poistettiin #520:n viimeistelyssä päällekkäisenä, kun otsikko lisättiin suoraan kenttien yhteyteen.
- WooCommercen samaa virheilmoitusta ei lisätä sessioon kahdesti. Kun yksittäin myytävä jäsenmaksutuote on jo ostoskorissa, uudesta lisäysyrityksestä näytetään vain yksi selkeä virheilmoitus.
- Jäsenmaksutuotteen ostaminen vaatii kirjautuneen WordPress-käyttäjän (#661).
  Vieras ei voi lisätä tuotetta ostoskoriin, ja vanhasta istunnosta palautunut
  jäsenmaksukori estetään uudelleen ostoskori-/kassavalidoinnissa. Ilmoitus
  ohjaa **Oma tili** -sivulle kirjautumaan tai luomaan tilin.

### Asetusten validointi ja oston esto

Määräaikainen jäsenmaksutuote (`annual_individual` tai `annual_family`) tarvitsee aina:

- sallitun jäsenmaksutyypin
- jäsenkauden täsmälleen muodossa `VVVV-VVVV`
- kelvollisen **Jäsenyys voimassa asti** -päivän

Jos julkaistavalta tuotteelta puuttuu jokin näistä, WooCommerce palauttaa tuotteen luonnokseksi ja näyttää ylläpidolle virheen. Sama tarkistus tehdään palvelimella tuotetta ostoskoriin lisättäessä sekä uudelleen ostoskorissa ja kassalla. Näin osto estyy myös, jos julkaistun tuotteen metadata vioittuu tai sitä muutetaan muuta kautta.

Ainaisjäsenyys (`lifetime`) ei tarvitse jäsenkautta eikä voimassaolopäivää.

Maksetun tilauksen käsittely käyttää samoja sääntöjä. Puutteellisesta tuotteesta ei kirjoiteta käyttäjälle vajaata jäsenyyttä eikä tilaukselle aseteta `_rytkoset_membership_order_processed`-lukitusta. Ylläpidolle jää tilausmuistiinpano, joka nimeää puuttuvan tiedon. Kun tuotteen asetukset on korjattu, tilaus voidaan käsitellä turvallisesti uudelleen. Onnistunut käsittely ja nykyinen ”jäsenyyttä ei koskaan lyhennetä” -haara merkitään edelleen käsitellyiksi, joten statuskoukku ei tee niitä kahdesti.

Tilauskäsittely ratkaisee jäsenyyden saajan ennen käyttäjämetan tallentamista.
Saajan valinta, jäsenyyden tallennus ja jäsenyyden kuittaus ovat erillisiä
vaiheita. Perhejäsenmaksun voimassaolo kohdistetaan päätilille erillään
perheenjäsenten tilikytkennöistä. Saajan tunniste tallennetaan tilausta
koskevia ylläpidon hyvitys- ja peruutusmuistutuksia varten.
Jos jäsenyystietojen tallennus epäonnistuu, tilaus jää uudelleen
käsiteltäväksi ja ylläpidon tilausmuistiinpano ohjaa tarkistamaan saajan tiedot.

### Lahjajäsenyyden tuoteluonnos (#783)

Avaa **Tuotteet → Kaikki tuotteet** ja valitse tavallisen henkilö-, perhe-
tai ainaisjäsenmaksutuotteen riviltä **Luo lahjatuotteen luonnos**. Toiminto
kopioi jäsenmaksutyypin, hinnan ja veroasetukset uuteen virtuaaliseen
tuotteeseen. Määräaikaisessa lahjassa kopioituvat myös jäsenkausi ja
voimassaolopäivä. Muokkaa uuden luonnoksen nimeä, kuvausta, hintaa ja SKU:ta
tarpeen mukaan. Jäsenkauden vaihtuessa luo uusi lahjaluonnos uuden kauden
jäsenmaksutuotteesta.

Lahjatuote pysyy poissa myynnistä, kunnes lahjakassa on käytettävissä.
Luonnoksia voi valmistella kussakin ympäristössä. Tuotteiden synkronoinnin ZIP-siirto
ohittaa ne. Jos luonnos lisätään tilaukselle käsin, maksulinkki on poissa
käytöstä, ja tilaukseen kirjataan ylläpidon muistiinpano, jos tilaus
siirretään käsittelyyn. Tällaisen tilauksen jäsenmaksurivit odottavat
ylläpidon tarkistusta, myös silloin kun tilauksessa on tavallinen jäsenmaksu.

### Rakenteiset jäsenkentät kassalla

Toteutus seuraa tapahtuman osallistujakenttien mallia (`inc/woocommerce-event-registration.php`, `docs/woocommerce-event-registration.md`):

- Kentät rekisteröidään WooCommerce Blocks -kassan lisäkenttärajapinnalla (`woocommerce_register_additional_checkout_field`, `location = order`): `rytkoset/member_X_name` ja `rytkoset/member_X_email` (X = 1–6).
- Teema julkaisee Checkout Blockille näytettävien rivien määrän Store API:n `cart.extensions.rytkoset_membership.member_row_count` -kentässä: 1 yksityis-/ainaisjäsenmaksulle, käyttäjän lisäämä määrä 1–6 perhejäsenmaksulle ja 0, kun korissa ei ole nimet vaativaa jäsenmaksua.
- Perhejäsenmaksu alkaa yhdestä rivistä. **+ Lisää jäsen** lisää uuden rivin ilman sivulatausta ja rivien 2–6 roskakoripainike poistaa rivin; riviä 1 ei voi poistaa. Poisto tiivistää myöhemmät arvot järjestykseen ja tyhjentää viimeisen rivin, jotta poistettu tieto ei tallennu tilaukselle.
- Rivimäärä tallennetaan WooCommerce-sessioon `extensionCartUpdate`-päivityksellä. Palvelin clampaa arvon aina tuotetyypin sallimaan väliin; `rytkoset_theme_membership_max_member_rows`-suodattimella voi muuttaa oletusmaksimia 6.
- Rivit, joiden indeksi ylittää `member_row_count`-arvon, piilotetaan ja niiden validointi ohitetaan ehdollisella JSON-skeemalla.
- Rivin 1 nimi ja sähköposti ovat pakollisia käyttäjätililtä luettuja tunnistetietoja. Ne näytetään kassalla vain luettavina ja näkyvät kontrollit asetetaan disabled-tilaan; lisärivit ovat valinnaisia ja muokattavia. Checkout-skripti pitää rivin 1 arvot datastoressa myös kontrollien lukitsemisen jälkeen, joten pakolliset arvot kulkevat Store API:lle. Sähköpostin muoto tarkistetaan `validate_callback`-funktiolla (`is_email`), tyhjät valinnaiset rivit ohitetaan ja palvelin hylkää edelleen manipuloidun pyynnön, jonka rivin 1 sähköposti ei vastaa kirjautuneen tilin `user_email`-arvoa. Tämä tekee tilaukseen kytketystä käyttäjästä yksiselitteisen päätilin; laskutussähköposti tai jäsenrivi ei voi siirtää jäsenyyttä toiselle tilille (#661).
- Kentät tallentuvat tilauksen lisäkentiksi order-metana (`_wc_other/rytkoset/member_X_name`, `_wc_other/rytkoset/member_X_email`).
- Tyhjien jäsenrivien lisäkenttämetat poistetaan uusilta Store API -tilauksilta, eikä tyhjiä rivejä näytetä tilausvahvistuksessa, sähköposteissa tai WooCommerce-adminissa.
- Kenttien autocomplete on rajattu pois, jotta selaimen autofill ei kirjoita arvoja vääriin riveihin.
- Dynaamisten kontrollien näppäimistö- ja ruudunlukijakäyttö on huomioitu: poistopainikkeilla on rivikohtaiset `aria-label`-tekstit, muutoksista ilmoitetaan live-alueella ja fokus siirtyy lisäyksen jälkeen uuden rivin nimeen sekä poiston jälkeen seuraavaan järkevään kontrolliin.
- Jäsenrivien yläpuolelle injektoidaan **Jäsentiedot**-osio-otsikko ja lyhyt ohjeteksti (`assets/js/membership-checkout-rows.js`); teksti vaihtuu perhe- ja yksilö-/ainaisjäsenmaksun välillä. Skripti latautuu aina, kun korissa on nimet vaativa jäsenmaksu — lisäys-/poistokontrollit renderöityvät vain perhejäsenmaksulla.
- Jäsen- ja muut tuotekohtaiset lisätiedot sekä mahdollinen tilausmuistiinpano näytetään ennen maksutapoja. Maksutavat ovat viimeinen muokattava osio ennen ehtoja ja teeman keltaista, pyöristettyä **Lähetä tilaus** -painiketta.

### Jäsen 1 -kenttien lukitus kirjautuneeseen käyttäjään (#521, #661)

Kun kirjautunut käyttäjä ostaa nimet vaativan jäsenmaksutuotteen, kassalla näytetään jäsenrivillä 1 käyttäjän omat tiedot lukittuina:

- Nimi: profiilin etu- ja sukunimi; jos ne puuttuvat, näyttönimi (`rytkoset_theme_get_membership_member_prefill_name()`).
- Sähköposti: tilin `user_email` (`rytkoset_theme_get_membership_member_prefill_email()`).
- Koskee kaikkia jäsenmaksutyyppejä, joilla `_rytkoset_member_names_required = yes`. Perhejäsenyydessä vain rivi 1 esitäytetään; rivit 2–6 jäävät tyhjiksi.
- Vierasostajille ei ole jäsenmaksun ostopolkua (#661); #518:n vanha vierastilauslogiikka säilyy vain historiallisten tilausten yhteensopivuutta varten.

Kentät rekisteröidään WooCommercen tukemalla `readOnly`-attribuutilla ja `aria-disabled="true"`-tilalla. Checkout-JS (`assets/js/membership-checkout-prefill.js`) pitää käyttäjätilin arvot checkout-datastoressa (`wc/store/checkout`, `setAdditionalFields`) ja asettaa renderöidyt kontrollit lisäksi HTML:n disabled-tilaan. Näin tietoja ei voi muokata, mutta pakolliset arvot eivät katoa Store API -pyynnöstä kuten tavallisen HTML-lomakkeen disabled-kentille voisi käydä. Synkronointia jatketaan lyhyen käynnistysikkunan ajan (15 s), koska Checkout Block voi mountin jälkeen hydratoida draft-tilauksen asynkronisesti ja palauttaa vanhan arvon. Mahdollinen vanha tai virheellinen draft-arvo korvataan aina käyttäjätilin tiedolla. WooCommercen palvelinpuolen oletusarvosuodatin (`woocommerce_get_default_value_for_*`) todettiin toteutuksessa epäluotettavaksi Block Checkoutin hydraatiosykleissä, joten sitä ei käytetä. Palvelimen sähköpostivalidointi säilyy suorien tai manipuloitujen API-pyyntöjen turvaverkkona, mutta sitä ei voi laukaista normaalista kassakäyttöliittymästä.

## Jäsenmaksutilausten käsittelymalli

Jäsenmaksutilaukset käsitellään toistaiseksi manuaalisesti WooCommerce-adminin tietojen perusteella.

WooCommerce Orders -listaan lisätään sarake:

- `Jäsenmaksu`

Sarake näyttää jäsenmaksutilauksille jäsenmaksun tyypin ja toimintakauden jäsenmaksuilla myös jäsenkauden, esimerkiksi:

- `Jäsenmaksu toimintakaudelle: Henkilö, 2026-2029`
- `Jäsenmaksu toimintakaudelle: Perhe, 2026-2029`
- `Ainaisjäsen`

Yksittäisen tilauksen admin-näkymään lisätään `Jäsenmaksu`-laatikko. Se näyttää:

- jäsenmaksun tyypin
- jäsenkauden
- tilauksen tilan
- yhteyshenkilön nimen, sähköpostin ja puhelinnumeron
- syötetyt jäsenet (nimi + sähköposti) rakenteisena listana
- asiakkaan kirjoittamat lisätiedot
- ylläpidon käsittelyohjeen

Jäsenet poimitaan suoraan rakenteisista jäsenkentistä manuaalista jäsenrekisteriin vientiä varten. Jos jäsenkentät ovat tyhjät eikä lisätietokentässä ole tietoja, tilausnäkymä näyttää ylläpidolle huomion. Vanhat tilaukset, joissa jäsenet on kirjattu vapaaseen lisätietokenttään (tilauksen muistiinpanoon), näkyvät adminissa edelleen kuten ennen.

## Uuden jäsenkauden käyttöönotto

Kun uusi toimintakausi otetaan käyttöön, sen jäsenmaksut tehdään uusina WooCommerce-tuotteina.

Vanhoja `2023-2026` tuotteita ei muokata uuteen kauteen, koska niitä tarvitaan tilaushistoriaa varten.

Suositeltu toimintamalli:

1. Kloonaa vanhat toimintakauden jäsenmaksutuotteet.
2. Vaihda tuotteiden nimet ja kuvaukset uudelle kaudelle muodossa
   `Jäsenmaksu toimintakaudelle VVVV–VVVV – henkilö` ja
   `Jäsenmaksu toimintakaudelle VVVV–VVVV – perhe`.
3. Anna uusille tuotteille uudet SKU:t:
   - `JASEN-2026-2029-YKSITYINEN`
   - `JASEN-2026-2029-PERHE`
4. Aseta jäsenmaksumetadatat:
   - `_rytkoset_membership_product = yes`
   - `_rytkoset_membership_type = annual_individual` tai `annual_family`
   - `_rytkoset_membership_period = 2026-2029`
   - **Jäsenyys voimassa asti** = uuden kauden sukukokouksen päivä (käytetään automaattisessa jäsenyyspäivityksessä #302)
   - `_rytkoset_member_names_required = yes`
5. Piilota vanhat `2023-2026` tuotteet kaupasta, kun niitä ei enää myydä.
6. Päivitä jäsenyyssivun linkit uusiin tuotteisiin.
7. Tee testitilaus ennen julkaisua.

Tuotetta ei voi julkaista ennen kuin yllä olevat määräaikaisen jäsenmaksun pakolliset metat ovat kelvolliset. Testitilauksessa kannattaa lisäksi varmistaa, että ostajan WordPress-käyttäjälle syntyy aktiivinen jäsenyys ja tilaukselle käsittelymerkintä.

## Testattu nyt

- Molemmat tuotteet ovat olemassa WooCommercessa oikeilla hinnoilla.
- Molemmat tuotteet ovat virtuaalisia ja myydään yksittäin.
- `Ainaisjäsenmaksu` on olemassa WooCommercessa hinnalla 100 EUR.
- `Ainaisjäsenmaksu` on virtuaalinen ja myydään yksittäin.
- Toimintakauden jäsenmaksutuote voidaan lisätä ostoskoriin.
- `Kassa`-sivu latautuu jäsenmaksutuotteen kanssa.
- Kassasivulle syötetään teeman kautta jäsenmaksuohje oikeassa sessiossa.
- `Ainaisjäsenmaksu` voidaan lisätä ostoskoriin ja `Kassa`-sivu latautuu oikein.
- `Ainaisjäsenmaksu` aktivoi saman jäsenrekisteriohjeen kuin toimintakauden jäsenmaksut.
- Yksittäin myytävän jäsenmaksutuotteen uusi lisäysyritys ei tuota kahta samaa ostoskori-ilmoitusta.
- Jäsenmaksutuotteet tunnistetaan adminissa jäsenmaksumetadatan perusteella.
- WooCommerce Orders -lista näyttää jäsenmaksutilauksille `Jäsenmaksu`-sarakkeen arvon.
- Jäsenmaksutilauksen admin-näkymässä näkyy käsittelyyn tarkoitettu `Jäsenmaksu`-laatikko.
- Puutteellinen määräaikainen jäsenmaksutuote jää luonnokseksi eikä sitä voi lisätä ostoskoriin tai ostaa.
- Puutteelliseen tuotemetadataan pysähtynyt tilaus jää ilman käsittelylukitusta ja voidaan käsitellä asetusten korjaamisen jälkeen uudelleen.
- Ainaisjäsenmaksu toimii ilman jäsenkautta ja voimassaolopäivää.

## Jätetään seuraaviin tiketteihin

- Jäsenyyden uusintalogiikka
- Jäsenrekisteri-integraatio
- Automaattiset jäsenyyden voimassaolomerkinnät
- WordPress-käyttäjään sidottu jäsenyyden tila
- Cron-pohjainen jäsenyyden vanheneminen
- Mahdollinen erillinen kuittaus- tai sähköpostiviesti jäsenmaksuille
