# Uutiskirjeet ja AcyMailing

Tämä dokumentti kuvaa uutiskirjeen tilauspaikkojen MVP-toteutuksen sekä ylläpitäjän perusprosessin uutiskirjeen laatimiseen, lähettämiseen ja listojen hallintaan.

## Käyttötarkoitus

Uutiskirjeen tilaus kerätään AcyMailingilla. Teema ei tallenna tilaajia omaan tietokantaan eikä käsittele lomakkeen lähetystä itse.

Ensimmäinen julkaistu tilauspaikka on sivuston footerin yläpuolinen pre-footer-kaista, joka näkyy koko sivustolla eikä vaadi erillisiä sivukohtaisia sisältömuutoksia. Tiketissä `#278` footer jaettiin pre-footeriin (uutiskirjekaista) ja slim footeriin (brändi, navigaatio, yhteystiedot, some). Etusivulla pre-footer on näyttävä iso lohko (`template-parts/pre-footer-large.php`), muilla sivuilla yksirivinen kompakti kaista (`template-parts/pre-footer-compact.php`). Molemmat käyttävät samaa AcyMailing-lomaketta.

Jatkoslicessä `#276` samaa AcyMailing-kohdelistaa käytetään myös vapaaehtoisissa opt-in-valinnoissa rekisteröitymisen, maksuttoman tapahtumailmoittautumisen ja WooCommerce-kassan yhteydessä.

## Lista

Uudet yleiset uutiskirjetilaukset ohjataan olemassa olevalle AcyMailing-listalle:

- `Rytkoset.net GDPR`

Uutta listaa ei luoda tätä MVP:tä varten. AcyMailingissa voi näkyä myös muita listoja, kuten hallituksen lista tai oletuksena syntynyt `Newsletters`, mutta niitä ei käytetä footerin yleiseen uutiskirjetilaukseen.

## Jäsenviestinnän erillinen lista (#535)

Jäsenviestintää varten käytetään omaa AcyMailing-listaa. Se ei ole yleinen
`Rytkoset.net GDPR` -uutiskirjelista, eikä listalle kuuluminen perustu
uutiskirjesuostumukseen. Listaa saa käyttää vain jäsenyyssuhteen hoitamiseen,
ei yleiseen markkinointiin.

Toteutuksessa:

- lista-ID asetetaan kohdassa **Ulkoasu → Mukauta → Uutiskirje → Jäsenviestinnän AcyMailing-listan ID**
- yleisen footer-lomakkeen käyttämä lista-ID hylätään jäsenlista-asetuksesta
- vastaanottajaksi hyväksytään vain käyttäjätilillinen, kelvollisen sähköpostin omaava aktiivinen jäsen
- aktiivinen oma toimintakauden henkilöjäsenyys, perhejäsenyys tai ainaisjäsenyys hyväksytään
- aktiiviseen perhejäsenyyteen linkitetty käyttäjä hyväksytään
- #525:n tiliä odottavat jäsenyydet ja `pending_account`-perherivit eivät kuulu listalle
- jäsenyysmetan tai perhelinkityksen muutos synkronoidaan tapahtumapohjaisesti
- manuaalinen listaperuutus (`status = 0`) ja tilaajan globaali esto (`active = 0`) säilytetään
- jäsenyyden päättyessä poistetaan vain jäsenlistakytkentä; tilaajatietuetta tai muita listoja ei poisteta
- synkronointi ei lähetä AcyMailingin vahvistus-, tervetulo- tai poistumisviestejä eikä laukaise AcyMailingin tilausautomaatioita
- päivittäinen WP-Cron-täsmäytys käsittelee sekä WordPress-käyttäjät että jäsenlistan nykyiset aktiiviset kytkennät
- oletuserä on 50 tietuetta ja seuraava erä ajastetaan minuutin päähän; eräkoko on rajattavissa suodattimella `rytkoset_theme_member_newsletter_batch_size` välille 1–200
- käyttäjä- ja AcyMailing-vaiheet käyttävät kasvavaa numeerista ID-kursoria, joten keskeytynyt ajo voidaan jatkaa idempotentisti
- myös poistetun käyttäjätilin jäsenlistalle jäänyt aktiivinen kytkentä poistuu AcyMailing-vaiheessa
- viiden minuutin lukko estää päällekkäiset erät; lukittuna saapunut ajo varmistaa uuden jatkoerän

Päivämäärän ylittyminen ei itsessään muuta user metaa. Päivittäinen täsmäytys
laskee siksi effective membership -tilan uudelleen ja poistaa vanhentuneen
jäsenen listakytkennän viimeistään seuraavassa loppuun asti edenneessä
päiväajossa. Ainaisjäsen pysyy mukana, ja usean oman tai perityn lähteen käyttäjä
poistuu vasta, kun effective membership ei enää ole aktiivinen.

Ajotila näkyy `wp-admin → Hallintapaneeli → Jäsenviestinnän synkronointi`:

- asetettu lista-ID ja käytössäolo
- onko ajo käynnissä, onnistunut, valmistunut virhein tai estynyt asetusvirheeseen
- aloitus, viimeisin valmistuminen ja viimeisin täysin onnistunut ajo
- käsiteltyjen, lisättyjen, poistettujen, ennallaan pysyneiden, suojattujen ja virheellisten tietueiden määrät
- viimeisin lyhyt virhekoodi ja aika

Kooste tallennetaan ei-autoloadattavaan
`rytkoset_member_newsletter_reconciliation`-optioon. Siihen ei tallenneta
nimiä, sähköpostiosoitteita tai viestisisältöjä.
Virheellinen tietue ei keskeytä muuta erää; seuraava päiväajo aloittaa uuden
täsmäytyksen ja yrittää tilanteen uudelleen. Tietokantahaun tai asetusten
laajuinen virhe päättää nykyisen ajon virhetilaan, jotta ylläpito näkee sen.

WP-Cron käynnistyy sivustoliikenteestä. Jos viimeisin onnistunut ajo ei päivity
päivittäin, tarkista ensin WordPressin cronin toiminta ja jäsenlista-asetus.

## Uutiskirjeen laatiminen ja lähettäminen

Tee varsinainen uutiskirjelähetys aina tuotannon WordPressissä (`rytkoset.net`). Kehitysympäristöä (`dev.rytkoset.net`) voi käyttää ulkoasun kokeiluun, mutta siellä ei pidä aktivoida tuotannon automaattista lähetystä tai käyttää oikeaa vastaanottajalistaa.

### 1. Luo kampanja

1. Avaa WordPress-adminissa `AcyMailing > Kampanjat` (`Campaigns`).
2. Luo uusi tavallinen kertaluonteinen kampanja tai kopioi aiempi, toimivaksi todettu uutiskirje.
3. Anna kampanjalle ylläpidossa tunnistettava nimi ja vastaanottajalle näkyvä aihe.
4. Tarkista lähettäjän nimeksi `Rytkösten sukuseura ry` ja käytä hyväksyttyä sukuseuran sähköpostiosoitetta.
5. Valitse vastaanottajalistaksi `Rytkoset.net GDPR`, ellei kyse ole erikseen sovitusta sisäisestä viestistä.

Älä lähetä yleistä uutiskirjettä AcyMailingin oletuslistalle `Newsletters` tai hallituksen sisäiselle listalle.

### 2. Laadi sisältö

Pidä viesti lyhyenä ja helposti silmäiltävänä:

- selkeä otsikko ja esikatseluteksti
- lyhyt tervehdys
- tärkein asia ensimmäisenä
- yksi selkeä toimintakehotus tai ensisijainen linkki
- linkit sivustolle mieluummin kuin pitkät tekstikokonaisuudet sähköpostissa
- tieto siitä, miksi vastaanottaja saa viestin
- toimiva tilauksen peruutuslinkki

Käytä olemassa olevaa hyväksyttyä uutiskirjepohjaa. Älä poista AcyMailingin dynaamisia tilauksen peruutus- tai selainversion linkkejä. Essential-lisenssillä `Built with AcyMailing` -brändäyksen voi poistaa kohdasta `AcyMailing > Asetukset > Sähköpostiasetukset > Sähköpostieditori`.

### 3. Tarkista ennen lähetystä

1. Avaa kampanjan esikatselu.
2. Lähetä AcyMailingin `Lähetä testi` -toiminnolla viesti vähintään yhdelle ylläpitäjän omalle osoitteelle.
3. Tarkista testiviesti sekä puhelimella että tietokoneella.
4. Avaa kaikki linkit ja tarkista, että ne johtavat tuotantoon eivätkä `dev.rytkoset.net`-osoitteeseen.
5. Tarkista lähettäjä, vastausosoite, aihe, esikatseluteksti, kohdelista ja vastaanottajien määrä.
6. Varmista, että peruutuslinkki ja selainversiolinkki näkyvät viestin lopussa.

Testilähetys ei lisää kampanjaa varsinaiseen lähetysjonoon eikä korvaa kohdelistan tarkistusta.

### 4. Lähetä kampanja

1. Valitse lähetys heti tai ajastettuna.
2. Hyväksy kampanjan vastaanottajalista ja lisää viesti AcyMailingin lähetysjonoon.
3. Älä yritä pakottaa kaikkia viestejä lähtemään kerralla. Tuotannon automaattinen lähetysprosessi purkaa jonoa asetetulla nopeudella.
4. Tarkista lähetyksen käynnistyttyä `AcyMailing > Asetukset > Jonoprosessi`: `Last Cron` päivittyy ja raportissa näkyy käsiteltyjen viestien määrä.
5. Tarkista lähetyksen valmistuttua kampanjan tilastoista onnistuneet ja epäonnistuneet lähetykset sekä mahdolliset peruutukset ja palautuneet viestit.

Jos lähetysjono ei etene seuraavan automaattisen cron-ajon jälkeen, älä luo kampanjaa uudelleen. Tarkista ensin cron, jono ja raportti, jotta sama viesti ei lähde vastaanottajille kahdesti.

## Tilaajien ja listojen hallinta

### Tilaajan tarkistaminen

1. Avaa `AcyMailing > Tilaajat` (`Subscribers`).
2. Hae henkilö sähköpostiosoitteella.
3. Avaa tilaaja ja tarkista, mille listoille osoite kuuluu sekä onko tilaus aktiivinen, vahvistamaton, peruttu tai estetty.

Sama sähköpostiosoite voi näkyä AcyMailingissa vain yhtenä tilaajana, vaikka se liittyisi useaan listaan.

### Tilaajan lisääminen

Suositeltu tapa on, että henkilö tilaa uutiskirjeen itse sivuston lomakkeella tai vapaaehtoisella opt-in-valinnalla. Lisää osoite ylläpidosta vain, jos henkilön suostumus on tiedossa:

1. Avaa `AcyMailing > Tilaajat`.
2. Luo uusi tilaaja tai avaa olemassa oleva.
3. Syötä ja tarkista sähköpostiosoite.
4. Liitä tilaaja listalle `Rytkoset.net GDPR`.
5. Tallenna.

Älä lisää jäsenrekisterin, tapahtuman tai verkkokaupan osoitteita uutiskirjelistalle ilman erillistä uutiskirjesuostumusta.

### Tilauksen poistaminen

Vastaanottajan kannattaa ensisijaisesti käyttää uutiskirjeen omaa `Peruuta tilaus` -linkkiä. Ylläpitäjä voi tarvittaessa avata tilaajan ja poistaa hänen tilauksensa listalta `Rytkoset.net GDPR`.

Älä poista koko tilaajatietuetta vain siksi, että henkilö peruu yhden listan tilauksen. Älä myöskään aktivoi peruttua tai estettyä tilausta uudelleen ilman uutta suostumusta.

### Listojen perushallinta

Listat löytyvät kohdasta `AcyMailing > Listat` (`Lists`):

- `Rytkoset.net GDPR` on yleisen uutiskirjeen tuotantolista.
- Hallituksen tai muun rajatun ryhmän listaa käytetään vain kyseisen ryhmän viestintään.
- Oletuslistaa `Newsletters` ei käytetä yleisen uutiskirjeen lähetyksiin.
- Älä nimeä, poista tai yhdistä `Rytkoset.net GDPR` -listaa ilman, että footer-lomakkeen ja teeman opt-inien toiminta tarkistetaan uudelleen.

Ennen CSV-tuontia ota varmuuskopio, varmista suostumuksen peruste ja tee ensin pieni koetuonti. Älä tuo WordPress-käyttäjiä tai vanhaa jäsenrekisteriä kokonaisuutena uutiskirjelistalle.

## Lähetysasetukset ja rajat

Tuotannon aiemmin dokumentoidut perusasetukset (tarkista nykyiset arvot ylläpidosta):

- AcyMailing Essential -lisenssi on kytketty vain tuotantoon.
- Automaattiset tehtävät ja AcyMailingin oma web-cron ovat tuotannossa aktiivisia.
- Kehitysympäristön automaattiset tehtävät pidetään deaktivoituina.
- Tuotannon jonoprosessi-asetus on yksi 18 viestin erä tunnissa (tilanne 24.12.2026). Ylläpitäjä päätti 26.12.2026 pitää sen. Asetus vastaa noin 18 viestin tuntirajaa, joten vältä muita massalähetyksiä samaan aikaan.
- Viestien välinen odotus voi olla `0` sekuntia, koska tuntiraja tehdään eräkoon ja ajovälin avulla.
- Lähetys on sallittu ympäri vuorokauden, ellei ylläpito erikseen rajaa lähetysaikaa.
- Epäonnistuneita lähetyksiä yritetään enintään asetettu määrä; toistuvasti epäonnistuvia osoitteita ei pidä palauttaa aktiivisiksi ilman syyn selvitystä.
- `Send a report`: vähintään `Only if an error occurs`.
- `Save the report`: `Only if AcyMailing executes an action`.

Esimerkiksi 180 vastaanottajan kampanja kestää noin 10 tuntia nopeudella 18 viestiä tunnissa. Kampanja kannattaa siksi lisätä jonoon riittävän aikaisin. AcyMailingin lisäksi myös muut sivuston sähköpostit käyttävät samaa palveluntarjoajan lähetyskapasiteettia, joten suurta uutiskirjelähetystä ei kannata ajoittaa samaan aikaan tapahtumien massaviestinnän kanssa. Testiviestit ja cron-raportitkin kuluttavat kapasiteettia.

Tuotannossa cronin toiminta tunnistetaan kohdasta `AcyMailing > Asetukset > Jonoprosessi`:

- `Last Run Time` päivittyy
- `Triggered from the IP` on AcyMailingin palvelun IP `178.23.155.178`
- raportissa näkyy käsiteltyjen, onnistuneiden ja epäonnistuneiden viestien määrä

Erillistä cPanel-cronia ei tarvita niin kauan kuin AcyMailingin oma web-cron toimii ja lähetysjono etenee.

## HTML-tuontipilotti #660

Tavoite on kokeilla yhtä todellista uutiskirjettä paikallisesta HTML-lähteestä
tuotannon AcyMailingiin. Alkuperäinen tavoiteaika oli ennen marraskuun 2026
lisenssiuusintaa. Ensimmäinen vaihe
sisältää luonnospohjan ja tämän työnkulun. Avoimet tarkistukset ja
tulokset ovat havaintolokissa: [newsletters/660-pilot/README.md](../newsletters/660-pilot/README.md).

Ensimmäinen todellinen kirje, joulutervehdys, lähetettiin 24.12.2026.
Kopioi pohja jokaiselle kirjeelle omaan hakemistoon `newsletters/VVVV-KK-aihe/`,
jotta `660-pilot/template.html` säilyy uudelleenkäytettävänä. Kirjekohtaiset hakemistot kuvineen ohitetaan gitissä:
lähetetty kirje säilyy tuotannon AcyMailingissa. Vaihda alla olevien
esikatselu- ja pakkauskomentojen `660-pilot` kirjeen oman hakemiston nimeksi.

### 1. Hyväksy sisältö ja muokkaa lähdettä

Lähde on `newsletters/660-pilot/template.html`. Täydennä hyväksytyt tekstit,
otsikko ja pääpainikkeen teksti sekä `href`-kohde. Poista kaikki `[TÄYDENNÄ: ...]`
-kohdat ja näkyvä luonnosvaroitus vasta sisältötarkistuksen jälkeen. Aseta
kampanjan aihe ja esikatseluteksti AcyMailingissa erikseen. Älä keksi tapahtumia,
päivämääriä tai jäsenetuja puuttuvan aineiston tilalle.

Pohja käyttää yhtä enintään 600 px leveää palstaa, asettelutaulukoita
(`role="presentation"`), inline-tyylejä ja tavallisia järjestelmäfontteja.
Se ei lataa WordPress-teeman CSS:ää eikä käytä flex/grid-asettelua, JavaScriptiä,
web-fontteja tai CSS-muuttujia. Sähköpostin literal-värit on otettu design
systemistä: inline-arvot säilyttävät perusulkoasun myös ilman head-tyylejä.
Mobiili- ja tumman tilan media queryt ovat lisäparannus, eivät peruslukemisen ehto.

Nykyinen pohja on kuvaton, koska hyväksyttyä kuva-aineistoa ei ole vielä valittu.
Jos kirjeeseen tulee kuva, lisää hyväksytty PNG/JPG-tiedosto `images/`-hakemistoon
ja käytä esimerkiksi `src="images/kuva.jpg"`. Anna kuvalle kuvaava `alt`,
leveysattribuutti sekä inline-tyyli `display: block; width: 100%; max-width: 536px;
height: auto; border: 0;`. Lisää tarvittaessa saman levyinen asettelutaulukko
Outlookia varten. Olennaisen tiedon pitää löytyä myös tekstinä kuvien ollessa
estettyinä. Ulkoiset kuvat tarvitsevat julkisen tuotannon HTTPS-osoitteen.
Koko palstan levyinen kuva (600 px) sijoitetaan omalle taulukkorivilleen ilman
sivumarginaaleja. Pienennä valokuva 1200 px leveäksi ja poista sen EXIF- ja sijaintitiedot.
AcyMailing 11.2.0 kopioi ZIPin `images/`-kuvat palvelimelle ja muuttaa
`src="images/..."`-polut täysiksi osoitteiksi, joten kuvia ei ladata erikseen
mediakirjastoon.

Pohjan dynaamiset linkit ovat:

```html
<a href="{readonline}{/readonline}">Lue selaimessa</a>
<a href="{unsubscribe}{/unsubscribe}">Peruuta uutiskirjeen tilaus</a>
```

Paikallisen AcyMailing 11.1.0:n koodi korvaa tyhjät tunnisteparit URL-osoitteilla;
ympäröivä linkki säilyttää inline-tyylinsä. Syntaksi tarkistettiin tiedostoista
`back/dynamics/online/OnlineInsertion.php` ja
`back/dynamics/subscription/SubscriptionInsertion.php`. Säilytä molemmat
tunnisteparit; älä korvaa peruutusta kiinteällä sivu- tai Oma tili -linkillä.
Vastaanottajakohtainen toiminta on todettava tuotannon testitilaajalla.

### 2. Tarkista localhostissa

Aja repon juuresta (Python 3:n vakio-HTTP-palvelin, ei lisäriippuvuuksia):

```bash
python3 -m http.server 8660 --bind 127.0.0.1 --directory newsletters/660-pilot
```

Avaa `http://localhost:8660/template.html`. Sammuta esikatselupalvelin
`Ctrl+C`:llä tarkistuksen jälkeen.

- Tarkista 320/375 px mobiilileveydet ja desktop: ei vaakavieritystä,
  tekstit rivittyvät, painikkeen ja linkkien fokus näkyy näppäimistöllä.
- Tarkista vaalea ja tumma tila sekä sisältö ilman kuvia ja head-tyylejä.
  Gmail voi muuntaa värit itse, joten tarkista tekstin, linkkien ja painikkeen
  kontrasti myös testiviestistä tummassa tilassa.
- Avaa kaikki tavalliset linkit ja varmista tuotannon kohdeosoitteet.
- Dynaamiset linkit ovat paikallisessa HTML-esikatselussa tunnisteita.
  Selain ei yksin todenna niiden toimintaa eikä sähköpostiohjelmien ulkoasua.

### 3. Pakkaa ZIP ja tuo malliksi

ZIPin juuressa pitää olla `template.html`. [AcyMailingin tuontiohje](https://docs.acymailing.com/main-pages/templates/import)
sallii lisäksi `css/`, `images/` ja `thumbnail.png`. Älä pakkaa luonnoshakemistoa
ylätasoksi äläkä sisällytä README:tä tai havaintolokia ZIPiin.

Kuvattoman pohjan pakkaus Linuxissa/WSL:ssä repon juuresta:

```bash
cd newsletters/660-pilot
python3 -m zipfile -c ../660-pilot.zip template.html
python3 -m zipfile -l ../660-pilot.zip
```

Jos olet lisännyt kuvat, lisää pakkauskomentoon `images` viimeiseksi argumentiksi.
Lisää `css` tai `thumbnail.png` vain, jos ne ovat olemassa. Generoitu
`newsletters/660-pilot.zip` ohitetaan gitissä; lähdetiedostot säilyvät versioituina.

1. Kokeile tuonti ensin localhostin AcyMailingissa, automaattiset tehtävät pois
   käytöstä. Paikallinen kokeilu ei tarvitse tuotannon tilaajarekisteriä.
2. Kun sisältö on hyväksytty, avaa tuotannon `AcyMailing > Mallit / Templates >
   Import` ja valitse ZIP. Tuonti on manuaalinen, erillään teeman deployista.
3. Tarkista tuotannon plugin-versio, mallin tekstit, kuvat, CSS, painike ja linkit.
   AcyMailing poimii HTML:n body-osan ja headin style-lohkot erilleen paikallisen
   version tuontikoodissa; `<title>` asettaa mallin nimen. Ulomman taulukon
   `lang="fi"` säilyttää sisältökielen, ja media queryssä oleva `body, html`
   -sääntö säilyttää marginaalit ja taustavärin myös AcyMailingin muodostamassa
   HTML:ssä. Pelkän `body`-säännön taustaväri poistetaan paikallisessa importterissa.
   Älä luota headin muihin asetuksiin: tarkista kampanjan aihe,
   esikatseluteksti, lähettäjä ja vastausosoite ylläpidossa.
4. Luo tuodusta mallista luonnoskampanja. Pidä kohdelistan valinta ja varsinainen
   lähetys erillään mallin tuonnista; tuonti ei ole hyväksymistestin tulos.
5. Jos muokkaat HTML:ää AcyMailingin editorissa, tarkista tallennuksen jälkeen
   uudelleen Outlookin ehdolliset kommentit, taulukot, luokat ja dynaamiset
   tunnisteet. Editorin tallennuskierrosta ei ole vielä todennettu.

### 4. Testaa oikeat sähköpostit ja henkilökohtaiset linkit

Lähetä ylläpitäjän hyväksymiin testiosoitteisiin ja tarkista vähintään kahdessa
erilaisessa sähköpostiohjelmassa, esimerkiksi Gmailissa ja Outlookissa, sekä
puhelimella. Tarkista kuvat myös estettyinä. Varmista, ettei viestiin jää
tunnisteita, localhost/dev-osoitteita tai luonnosmerkintöjä.

Pelkkä mallin testilähetys ei riitä listakohtaisen peruutuksen hyväksyntään.
Käytä erillistä testilistaa ja testitilaajaa, lähetä sille kampanja ja varmista,
että henkilökohtainen peruutus koskee kampanjan listaa sekä että selainversio
avautuu. Peruutussivu näyttää vain listat, joilla `Näkyvä` on päällä: tarkista, että
`Rytkoset.net GDPR` näkyy sivulla omalla kytkimellään. Älä testaa peruutusta oikean tilaajan tunnisteilla. Säilytä havaintolokissa
vain tekninen tulos ja sähköpostiohjelmien nimet/versiot.

### 5. Todista jonon toiminta ja tee lisenssipäätös

Käytössä oleva asetus: **Automatic only**, yksi erä ajossa, 18 viestiä erässä,
lähetysväli yksi tunti. Tarkista kaikki kolme arvoa; useampi erä
samassa ajossa kasvattaisi määrää. Essentialin automaattiset tehtävät ja cron
tarvitaan, jotta selain voidaan sulkea. Tarkista nykyisen version kentät
[jonoprosessin ohjeesta](https://docs.acymailing.com/setup/configuration/queue-process).

Kokeile ensin erillisellä testikampanjalla ja hyväksytyillä testivastaanottajilla.
Sulje lähettävä selain ja seuraa vähintään kahden peräkkäisen erän aikaleimoja,
määriä ja cron-raporttia. Tarkista myös tunnin kokonaismäärä: palveluntarjoajan
noin 18 viestin raja koskee muita WordPress-viestejäkin. Tarkista nykyinen raja
palveluntarjoajalta ennen oikeaa lähetystä. Cron-raportit, testiviestit ja
tapahtumaviestit on huomioitava; käytä tarvittaessa hitaampaa jonoa. Jos rajaa
tai jonon toimintaa ei pystytä varmistamaan, jätä oikea kampanja luonnokseksi.

Kirjaa pilotin jälkeen havaintolokiin päätös ja peruste: uusitaan AcyMailing
Essential tai selvitetään The Newsletter Plugin -vaihto erillisenä työnä.
Tarkista uusinnan ajantasainen lisenssihinta ja paketti; Sending Serviceä ei
tarvita pelkän HTML-tuonnin takia. Hintaa tai lisenssipäätöstä ei lukita tässä
ensimmäisessä vaiheessa.

## Footer-lomakkeen käyttöönotto

1. Avaa WordPress-adminissa `AcyMailing > Subscription forms`.
2. Luo tai tarkista `Shortcode`-tyyppinen lomake.
3. Aseta lomakkeen listaksi `Rytkoset.net GDPR`.
4. Pidä lomake lyhyenä:
   - sähköpostiosoite
   - tilauspainike
   - tietosuojalinkki tai suostumusteksti AcyMailingin lomakeasetuksista
5. Jos AcyMailing-lomakkeessa on source-asetus, käytä arvoa `footer`.
6. Kopioi lomakkeen shortcode muodossa `[acymailing_form_shortcode id="..."]`.
7. Avaa `Ulkoasu > Mukauta > Uutiskirje`.
8. Liitä shortcode kenttään `AcyMailing-lomakkeen shortcode`.
9. Tallenna ja testaa footer.

Älä valitse AcyMailingin omaa `Footer`-lomaketyyppiä tässä MVP:ssä. Se on AcyMailingin automaattinen footer-display ja paikallisen plugin-koodin perusteella Enterprise-ominaisuus. Teeman toteutus käyttää sen sijaan Essentialissa käytettävissä olevaa shortcode-lomaketta ja sijoittaa sen itse sivuston footeriin.

Footer ei näytä uutiskirjeblokkia, jos shortcode on tyhjä, AcyMailing ei ole aktiivinen tai shortcode ei renderöi lomaketta.

## Suositellut AcyMailing-asetukset

Footerin uutiskirjelomake on tarkoitettu myös kävijöille, joilla ei ole WordPress-käyttäjätunnusta. AcyMailing luo tai päivittää AcyMailing-tilaajan, mutta ei luo WordPress-käyttäjää.

Suositeltu asetuspolku on `AcyMailing > Configuration > Subscription`:

- `Allow non-logged in users`: päällä
- `Auto-generate User's name`: päällä, jos lomakkeella kysytään vain sähköpostiosoite
- `Require confirmation`: projektin päätös
- `Allow subscriber data modifications without authentication`: `Only their subscription`

Jos `Require confirmation` on päällä, tilaaja saa vahvistusviestin ennen kuin tilaus vahvistuu. Jos se on pois päältä, sähköpostiosoite voidaan lisätä listalle heti lomakkeen lähetyksestä. Vahvistuksen poistaminen tekee tilauksesta helpomman, mutta lisää väärien tai toisen henkilön sähköpostiosoitteiden tilaamisen riskiä.

Tietosuostumus tai tietosuojalinkki kannattaa pitää lomakkeella erillään sähköpostivahvistuksesta. Se ei ole tekninen kaksoisvahvistus, vaan kertoo mihin tilaaja antaa suostumuksen.

## Lomakkeen kieli

Footerissa näkyvät AcyMailing-lomakkeen omat tekstit, kuten `Email`, `I agree with the Privacy policy` ja `Privacy policy`, tulevat AcyMailingin käännösavaimista eivätkä teemasta.

Suomenkielinen lomake otetaan käyttöön AcyMailingin asetuksista:

1. Varmista WordPressissä, että `Asetukset > Yleinen > Sivuston kieli` on `Suomi`.
2. Avaa `AcyMailing > Configuration > Languages`.
3. Lisää tai avaa `Suomi` / `fi-FI`.
4. Jos AcyMailing ehdottaa uusimman kielitiedoston lataamista, lataa se ja tallenna kieli.
5. Päivitä footer ja testaa lomake kirjautumattomana.

Jos tekstit jäävät englanniksi, tarkista AcyMailingin `fi-FI`-kielestä ainakin nämä avaimet (kaksi viimeistä kuuluvat peruutussivulle):

```ini
ACYM_EMAIL="Sähköposti"
ACYM_PRIVACY_POLICY="tietosuojaselosteen"
ACYM_I_AGREE_PRIVACY="Hyväksyn %s"
ACYM_SHARE_YOUR_REASONS="Haluatko kertoa, miksi perut tilauksen?"
ACYM_SUBSCRIPTION_UPDATED_OK="Tilausasetukset päivitetty."
```

Lomakkeen `Display only for those languages: Suomi` rajaa lomakkeen näkymistä kielen perusteella, mutta se ei yksin käännä lomakkeen tekstejä.

Englannin kieltä ei kannata poistaa AcyMailingista, vaikka sivusto on vain suomeksi. AcyMailingin plugin-koodissa `en-US` on oletus- ja fallback-kieli, jota käytetään, jos nykyisen kielen käännöstä ei löydy. Suomenkielisyys kannattaa tehdä `fi-FI`-käännöksillä tai `fi-FI` custom translations -kentällä.

## Toteutus teemassa

Toteutus on tiedostossa `wp-content/themes/rytkoset-theme/inc/newsletter.php`.

Teema:

- lisää Customizer-asetuksen `rytkoset_theme_newsletter_shortcode`
- hyväksyy footerissa vain AcyMailingin `acymailing_form_shortcode`-shortcoden
- renderöi lomakkeen footerissa vain, kun AcyMailing-shortcode on käytettävissä
- piilottaa koko pre-footer-kaistan kirjautuneelta käyttäjältä, joka on jo aktiivisena tilaajana lomakkeen kohdelistalla (`rytkoset_theme_get_footer_newsletter_form()` palauttaa tyhjän merkkijonon, jolloin partial ei renderöi mitään)
- näyttää kirjautuneelle käyttäjälle pelkän tilauspainikkeen, jos käyttäjä ei vielä ole kohdelistan tilaaja; painike käyttää kirjautuneen käyttäjän sähköpostiosoitetta piilotettuna kenttänä
- vaihtaa kirjautuneen käyttäjän tilauspainikkeen onnistuneen AcyMailing-vastauksen jälkeen heti tekstiksi `Olet jo uutiskirjeen tilaaja.`, jotta käyttäjän ei tarvitse päivittää sivua nähdäkseen tilan
- tarjoaa yhteisen AcyMailing-helperin, jolla rekisteröityminen, maksuton tapahtumailmoittautuminen ja WooCommerce-kassa voivat tilata sähköpostiosoitteen samalle kohdelistalle
- tarjoaa My Account -näkymälle perumishelperin, joka hakee AcyMailing-tilaajan kirjautuneen käyttäjän sähköpostilla ja peruu vain yleisen uutiskirjelistan tilauksen AcyMailingin `unsubscribe()`-API:lla
- näyttää opt-in-checkboxin vain, jos footer-shortcode ja sen AcyMailing-kohdelista ovat käytettävissä
- piilottaa opt-in-checkboxin kirjautuneelta käyttäjältä, joka on jo kohdelistan aktiivinen tilaaja
- poistaa footerissa renderöidystä AcyMailing-lomakkeesta lomakkeen omat sisäiset `<style>`-tagit, jotta AcyMailingin shortcode-preview-tyylit eivät tee footeriin erillistä valkoista laatikkoa
- muotoilee lomakkeen scoped-tyyleillä tiedostossa `assets/css/footer.css`

AcyMailingin plugin-koodissa automaattiset popup/header/footer-lomakkeet tarkistetaan Enterprise-tasoa vasten, mutta shortcode rekisteröidään erikseen WordPress-shortcodena. Siksi teema ei riipu Enterprise-footer-ominaisuudesta.

Kirjautuneen käyttäjän tilaustila tarkistetaan AcyMailingin tauluista `wp_acym_user` ja `wp_acym_user_has_list`. Tarkistus käyttää footer-shortcoden lomake-ID:tä ja lomakkeen listavalintoja, joten listan numeerista ID:tä ei kovakoodata teemaan.

## Oma tili -välilehti

WooCommercen Oma tili -sivulla on kirjautuneelle käyttäjälle `Uutiskirje`-välilehti (`/oma-tili/uutiskirje/`). Endpointin avain on `rytkoset_newsletter` ja julkinen slug `uutiskirje`.

Välilehti näyttää vain kirjautuneen käyttäjän oman WordPress-tilin sähköpostiosoitteen uutiskirjetilan. Näkymässä ei ole avointa sähköpostikenttää, eikä sillä voi tilata tai perua toisen osoitteen tilausta.

Toiminnot:

- jos käyttäjä ei ole yleisen uutiskirjelistan aktiivinen tilaaja, hän näkee `Tilaa uutiskirje` -painikkeen
- jos käyttäjä on aktiivinen tilaaja, hän näkee `Peru tilaus` -painikkeen
- molemmat toiminnot lähetetään POST-pyyntönä WordPress-noncella
- tilaus käyttää samaa `rytkoset_theme_subscribe_email_to_newsletter()`-helperiä kuin muut opt-in-paikat
- peruminen ei poista AcyMailing-tilaajatietuetta, vaan merkitsee vain footer-shortcoden kohdelistan tilauksen perutuksi AcyMailingin omalla `unsubscribe()`-mekanismilla
- onnistumis- ja virheviestit näytetään WooCommercen noticeina

Endpoint rekisteröidään teemassa WooCommercen `woocommerce_get_query_vars` -suodattimella. Rewrite-säännöt flushataan versionoidulla option-vartijalla, joka tarkistaa myös tallennetut rewrite-säännöt, jotta olemassa olevat asennukset eivät jää 404-tilaan.

## Opt-in-paikat

Uutiskirjeen vapaaehtoinen opt-in on käytössä näissä työnkuluissa:

- WordPress-rekisteröityminen: checkbox `Tilaa uutiskirje`, ei oletuksena valittu. Valittu opt-in käsitellään `user_register`-hookissa.
- Maksuton tapahtumailmoittautuminen: checkbox näkyy lomakkeella, jos käyttäjä ei ole kirjautuneena jo tilaaja. Tilaus käsitellään vasta onnistuneen ilmoittautumisen tallennuksen jälkeen.
- WooCommerce Checkout Block: checkbox `Tilaa sukuseuran uutiskirje tähän osoitteeseen` näkyy Yhteystiedot-osiossa sähköpostikentän alla (`location => 'contact'`, #520) kaikille tilauksille, paitsi kirjautuneelle jo tilaajana olevalle käyttäjälle. Arvo tallentuu edelleen samaan `_wc_other/rytkoset/newsletter_opt_in` -tilausmetaan, ja tilaus käsitellään Store API -checkoutin order processed -hookissa.

Kirjautumattomille käyttäjille opt-in näytetään, koska tilaustilaa ei voi päätellä luotettavasti ennen sähköpostiosoitteen syöttämistä. Jos syötetty sähköposti on jo tilaaja, integraatio käsittelee tilanteen onnistumisena eikä näytä käyttäjälle virhettä.

AcyMailingin `Require confirmation` -asetus määrää, vaatiiko uusi tilaus sähköpostivahvistuksen. Teema ei ohita AcyMailingin double opt-in -asetusta.

## Testaus

Testaa käyttöönoton jälkeen:

- etusivun iso pre-footer ja alasivujen kompakti kaista näyttävät lomakkeen desktopissa ja mobiilissa
- slim footer (brändi, navigaatio, yhteystiedot, some) näkyy kaikilla sivuilla
- lomake toimii näppäimistöllä ja focus-tila näkyy
- tumma teema näyttää kentät ja painikkeet luettavasti
- kirjautumaton käyttäjä voi tilata uutiskirjeen, jos AcyMailing-asetukset sallivat sen
- kirjautunut käyttäjä, joka ei ole kohdelistan tilaaja, voi tilata uutiskirjeen ilman sähköpostiosoitteen uudelleenkirjoittamista
- kirjautuneen käyttäjän tilauspainike näyttää lähetyksen aikana tilan `Tilataan...` ja onnistumisen jälkeen tekstin `Olet jo uutiskirjeen tilaaja.`
- kirjautunut käyttäjä, joka on jo kohdelistan tilaaja, ei näe pre-footer-kaistaa lainkaan (vain slim footer)
- Oma tili -> Uutiskirje näyttää kirjautuneen käyttäjän tilaustilan ja toimii ilman 404-virhettä
- Oma tili -> Uutiskirje: ei tilaaja voi tilata uutiskirjeen yhdellä painikkeella ja sivun uusi lataus näyttää tilan muuttuneen
- Oma tili -> Uutiskirje: tilaaja voi perua uutiskirjeen yleisen listatilauksen yhdellä painikkeella ja sivun uusi lataus näyttää tilan muuttuneen
- Oma tili -> Uutiskirje: POST ilman oikeaa noncea ei muuta tilausta
- rekisteröitymisen opt-in lisää uuden käyttäjän sähköpostin uutiskirjelistalle
- maksuttoman tapahtumailmoittautumisen opt-in lisää ilmoittautujan sähköpostin uutiskirjelistalle eikä estä ilmoittautumista, jos AcyMailing-tilaus epäonnistuu
- WooCommerce-kassan opt-in lisää billing email -osoitteen uutiskirjelistalle eikä estä tilausta, jos AcyMailing-tilaus epäonnistuu
- kirjautunut jo tilaaja ei näe tapahtuma- tai kassalomakkeiden opt-in-checkboxia
- testiosoite ilmestyy AcyMailingin tilaajiin listalle `Rytkoset.net GDPR`

Jos frontendissä näkyy virhe `You are not allowed to modify this user`, testaa lomake kirjautumattomana tai käytä kirjautuneen WordPress-käyttäjän omaa sähköpostiosoitetta. AcyMailing voi estää tilanteen, jossa kirjautunut käyttäjä yrittää tilata tai muokata eri sähköpostiosoitteen tilausta.

## Tuotantoonvienti ja ensimmäinen lähetys

Tämä checklist kattaa tiketin `#109`: tuotannon listojen ja asetusten tarkistus, ensimmäisen oikean lähetyksen suunnittelu, hallittu lähetys ja havaintojen kirjaaminen.

Ennen lähetystä tarkista tuotannossa:

- AcyMailing-lisenssi on kytketty ja automaattinen lähetysprosessi on aktiivinen.
- AcyMailingin oma web-cron-palvelu toimii: `Last Cron` päivittyy AcyMailingin palvelun IP:stä ja testikampanja lähtee jonosta automaattisesti.
- Kohdelista on `Rytkoset.net GDPR`; älä lähetä oletuslistalle `Newsletters` tai hallituksen sisäiselle listalle, ellei lähetyksen tarkoitus erikseen sitä vaadi.
- Footerin shortcode-lomake käyttää samaa kohdelistaa kuin opt-in-paikat.
- Tilaajien määrä ja vastaanottajalista on silmäilty ennen lähetystä; poista selvästi virheelliset tai testiosoitteet.
- Lähettäjän nimi, lähettäjän osoite ja vastausosoite ovat sukuseuran hyväksymät.
- Uutiskirjeen kieli, otsikko, esikatseluteksti, linkit ja tietosuojalinkki on tarkistettu.
- Testilähetys on lähetetty vähintään yhdelle ylläpitäjän omalle osoitteelle ja tarkistettu mobiilissa sekä desktopissa.
- Lähetysnopeus huomioi palvelun noin 18 sähköpostin tuntirajan; jos vastaanottajia on paljon, käytä AcyMailingin jonoa/automaattista lähetysprosessia äläkä pakota koko lähetystä kerralla.

### cPanel-cron

AcyMailingin oma web-cron-palvelu on ensisijainen ratkaisu tässä tuotantokäytössä. cPanel-cronia ei tarvita uutiskirjejonon käsittelyyn, jos AcyMailingin oma web-cron päivittyy ja testilähetys lähtee jonosta automaattisesti.

AcyMailingin oma web-cron-palvelu on käytössä, jos AcyMailingin `Last Cron` -kohdassa näkyy viimeisin ajokerta ja `Triggered from the IP` on AcyMailingin palvelun IP, esimerkiksi `178.23.155.178`. Silloin AcyMailingin palvelin triggeröi sivustoa, eikä cPanel-cron ole välttämättä tarpeellinen ensimmäistä lähetystä varten.

Tuotannossa 9.6.2026 lisenssin siirron jälkeen testikampanja lähti AcyMailingin web-cronin kautta: 3 viestiä käsiteltiin, 3 onnistui ja 0 epäonnistui. Tämä vahvistaa, että automaattinen lähetysprosessi toimii ilman erillistä cPanel-cronia.

Jos vanhassa cPanel-cronissa on Joomla-ajan URL, esimerkiksi `option=com_acym`, sen voi poistaa sen jälkeen, kun AcyMailingin web-cron on todettu toimivaksi. Älä korvaa sitä uudella cPanel-cronilla, ellei AcyMailingin oma web-cron lakkaa toimimasta tai lähetysjono ei etene.

Jos cPanel-cron tarvitaan myöhemmin fallbackiksi:

1. Avaa AcyMailingin asetuksista CRON-/Queue process -kohta.
2. Kopioi AcyMailingin näyttämä tuotannon CRON-URL. Älä kirjoita osoitetta käsin äläkä tallenna sitä repoon, koska osoite voi sisältää sivustokohtaisen avaimen.
3. Testaa URL avaamalla se selaimessa kirjautuneena ylläpitäjänä. AcyMailingin pitää näyttää onnistunut cron-triggeröinti tai päivittää viimeisin ajokerta.
4. Avaa cPanelissa `Cron Jobs`.
5. Valitse ajoväli AcyMailingin asetuksen mukaan. Käytä mieluummin samaa tai harvempaa väliä kuin AcyMailingin lähetysprosessin oma väli.
6. Lisää komento muodossa:

```bash
wget -q -O /dev/null "https://example.com/ACYMAILING_CRON_URL" >/dev/null 2>&1
```

Jos palvelimella ei ole `wget`-komentoa, käytä vastaavaa `curl`-komentoa:

```bash
curl -fsS "https://example.com/ACYMAILING_CRON_URL" >/dev/null 2>&1
```

Pidä URL lainausmerkeissä, koska CRON-URL voi sisältää `&`-merkkejä. Ensimmäisen ajon jälkeen tarkista AcyMailingista viimeisin cron-ajo ja jonon eteneminen. Jos cPanel lähettää cron-outputin sähköpostiin, hiljennys `>/dev/null 2>&1` estää turhat ilmoitukset vasta, kun toiminta on todettu.

Varsinainen ylläpitäjän lähetysprosessi on kuvattu tämän dokumentin kohdassa [Uutiskirjeen laatiminen ja lähettäminen](#uutiskirjeen-laatiminen-ja-lähettäminen).

Kirjaa ensimmäisen lähetyksen jälkeen jatkoa varten:

- lähetyksen päivämäärä ja kellonaika
- kohdelista
- vastaanottajien määrä
- lähetyksen aihe
- havaittu tekninen ongelma, jos sellainen tuli vastaan
- jatkotoimenpide, jos bounceja, virheellisiä osoitteita tai palautetta tuli

## Rajaukset

Tämä MVP ei sisällä:

- AcyMailing-automaatioita tai kuittiviestejä
- yleistä uutiskirjepohjajärjestelmää, automaattista HTML-tuontia tai SMTP-asetuksia; #660 lisää yhden paikallisen pilottiluonnoksen

Paikallisessa plugin-koodissa ei ole mukana erillistä AcyMailing WooCommerce -integraatiolisäosaa. Checkout-opt-in toteutetaan siksi teeman kevyellä WooCommerce Blocks -hookilla.

## Teeman sähköpostien lähettäjä

`inc/email.php` korvaa vain WordPressin oletuslähettäjän
`wp_mail_from`/`wp_mail_from_name`-suotimilla. Nimi on **Rytkösten sukuseura ry**
ja osoite tulee `rytkoset_theme_get_contact_email()`-funktiosta; erikseen
asetettua lähettäjää ei korvata.
