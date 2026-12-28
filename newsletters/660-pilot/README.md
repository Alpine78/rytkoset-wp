# Uutiskirjepilotti #660 – paikallinen luonnos

Tila: **uudelleenkäytettävä pohja**. Ensimmäinen todellinen kirje, joulutervehdys,
lähetettiin 24.12.2026. Kopioi pohja uutta kirjettä varten omaan hakemistoon.

`template.html` on muokattava lähde. Aloita täyttämällä:

- kirjeen aihe ja näkyvä otsikko
- AcyMailingiin asetettava esikatseluteksti
- johdanto ja sisältöosioiden hyväksytyt tekstit
- pääpainikkeen teksti ja tuotannon kohdeosoite (`href`)
- mahdollinen kuva, sen käyttöoikeus ja vaihtoehtoinen teksti
- lähettäjän ja vastausosoitteen hyväksytyt asetukset AcyMailingissa

Korvaa kaikki `[TÄYDENNÄ: ...]`-kohdat. Vaihda `<title>` kuvaamaan kirjeen
nimeä ja poista näkyvä luonnosvaroitus vasta sisältötarkistuksen jälkeen.
Kirjeen aihe ja esikatseluteksti asetetaan lisäksi AcyMailingin kampanjassa.
Älä lisää vastaanottajalistoja, tilaajatietoja tai henkilökohtaisia linkkejä repoon.

## Esikatselu ja tuonti

Työnkulku, ZIP-pakkaus ja hyväksymistestit:
[docs/newsletter.md](../../docs/newsletter.md#html-tuontipilotti-660).

Pohja on tarkoitettu yleiselle `Rytkoset.net GDPR` -uutiskirjelistalle.
Jäsenviestinnän erillinen lista ei kuulu tähän pilottiin.

## Pilotin havaintoloki

Kirjaa tähän vain tekniset havainnot; älä tallenna testivastaanottajien osoitteita,
henkilökohtaisia peruutuslinkkejä, cron-avaimia tai tilaajarekisterin tietoja.

| Tarkistus | Tulos |
| --- | --- |
| Todellinen kirje ja hyväksytty aineisto | 24.12.2026: joulutervehdys, ylläpitäjän aineisto ja kuva |
| Lähetys tilaajille | 24.12.2026: 168 vastaanottajaa. Tilasto 26.12.2026: lähetys onnistui 100 %, avausprosentti 45,83, klikkausprosentti 13,10, palautuksia ja peruutuksia 0 %. |
| Paikallinen mobiili-, desktop-, tumma tila- ja fokustarkistus | 3.10.2026: Chromium, 320/375/1200 px, vaalea/tumma, ei vaakavieritystä ja näkyvä painikefokus; myös head-CSS:n poistaminen tarkistettu |
| Paikallinen AcyMailing-tuonti ja tyylien säilyminen | 3.10.2026: ZIP purettu ja tuotu 11.1.0:n omalla importterilla WP-CLI:stä; taulukot, Outlook-kommentit, painike, kieli, body-reset, tumma CSS ja dynaamisten URL-tunnisteiden korvaus tarkistettu. Renderöity HTML tarkistettu myös Chromiumissa. Ei lähetetty sähköpostia; ylläpidon upload/editorikierros odottaa. |
| Claude-review-loop | 3.10.2026: kolme lukukierrosta. Korjattu kielimerkinnän, body-resetin, taustavärin ja lähettäjä-metan havainnot; viimeisellä kierroksella ei korjattavia löydöksiä. |
| Tuotannon AcyMailing-versio ja ZIP-tuonti | 24.12.2026: kirje tuotu ja lähetetty; versio kirjaamatta |
| Kuvat, painike ja kaikki tuotantolinkit | 24.12.2026: kuva ja painike näkyivät oikein; linkkien klikkauksia tilastossa. Jokaista linkkiä ei kirjattu erikseen. |
| Selainversio | 24.12.2026: Lue selaimessa -linkki toimi |
| Henkilökohtainen peruutus testitilaajalla | 27.12.2026: `Rytkoset.net GDPR` näkyi peruutussivulla, ja sen peruutus tallentui. Testilistan tilaus säilyi. |
| Kaksi sähköpostiohjelmaa ja mobiili | 24.12.2026: ulkoasu oikein Thunderbirdissä ja iPhonen Mailissa. Tilastossa avauksia myös Gmailissa; Outlookia ei tarkistettu. |
| Jono enintään 16 viestiä tunnissa ilman avointa selainistuntoa | Jono etenee selain suljettuna. Ylläpitäjän päätös 26.12.2026: pidetään nykyinen 18 viestiä kerran tunnissa eikä hidasteta tahtia 16 viestiin. |
| Lisenssipäätös | AcyMailing Essential uusittu; vaihtoa The Newsletter Pluginiin ei tarvita |
