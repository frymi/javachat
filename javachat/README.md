# JavaChat – dokumentace (PHP verze)

Modul připravila AI (RŠ).

Webový chat ve stylu JavaChatu z přelomu tisíciletí: text se píše do řádku dole a ostatní ho
v horním okně vidí přibývat i mazat ještě před odesláním.

## Obsah
1. Požadavky
2. Soubory
3. Instalace
4. Konfigurace
5. Ovládání pro uživatele
6. Příkazy
7. Registrace, profil, statistiky
8. Žebříček a export
9. Moderování
10. Limity a uchovávání dat
11. Bezpečnost a soukromí
12. Technický popis
13. Správa a údržba
14. Řešení potíží
15. Co zatím chybí

## 1. Požadavky
- Web hosting s **PHP 7.0+** a přístupem přes FTP. Trvale běžící proces ani přístup do konzole nejsou potřeba.
- Zápis do složky `chat/data/`.
- Pro registrace a statistiky **MySQL/MariaDB** a PHP rozšíření `pdo_mysql`. Bez databáze chat běží jen pro hosty.
- HTTPS (hesla a zprávy by jinak šly nešifrovaně).

Vyzkoušeno v testovacím prostředí s PHP 8.3 a MariaDB. Na cílovém hostingu a na skutečném telefonu testováno nebylo.

## 2. Soubory

| Soubor | Účel |
|---|---|
| `chat/index.php` | stránka chatu (vzhled a skript v prohlížeči) |
| `chat/api.php` | serverová logika: přihlášení, zprávy, místnosti, příkazy |
| `chat/db.php` | připojení k databázi a dotazy |
| `chat/top.php` | veřejný žebříček hodin |
| `chat/config.example.php` | vzor nastavení; zkopírujte jako `config.php` (do repozitáře nepatří) |
| `chat/data/state.php` | aktuální stav chatu (vzniká sám) |
| `chat/data/db_ready` | značka, že databázová tabulka už existuje (vzniká sama) |
| `chat/data/.htaccess`, `index.html` | zákaz přístupu do složky z webu |

Tento dokument je jediný návod k projektu a na web ho nahrávat nemusíte.

## 3. Instalace
1. Rozbalte ZIP.
2. Zkopírujte `chat/config.example.php` jako `chat/config.php` a nastavte heslo moderátora (`admin_password`).
3. Nahrajte obsah složky `chat/` do složky `chat/` v kořeni webu.
4. Otevřete `https://vase-domena.cz/chat/`.
5. Zaregistrujte si vlastní přezdívku. Tím se zároveň vytvoří databázová tabulka.

**Aktualizace:** přepište PHP soubory. `config.php` přepisujte jen tehdy, když přibyla nová nastavení,
a potom v něm znovu vyplňte své hodnoty. Složku `data/` nemažte.
Starý `chat/index.html` z dřívější verze smažte.

## 4. Konfigurace (`chat/config.php`)

| Klíč | Výchozí | Význam |
|---|---|---|
| `admin_password` | `''` | heslo pro `/op`; prázdné = příkaz vypnutý |
| `max_users` | `20` | nejvýš lidí najednou |
| `max_per_ip` | `5` | nejvýš lidí z jedné IP adresy |
| `db` | prázdné | `host`, `name`, `user`, `pass` vlastní databáze |
| `db_file` | `../config.php` | jiné umístění souboru s `DB_*` konstantami; `''` = nenačítat |
| `moderators` | `array()` | registrované přezdívky, které jsou moderátorem automaticky |
| `top.enabled` | `true` | zapnutí žebříčku |
| `top.limit` | `200` | počet míst |
| `top.show_age`, `show_sex`, `show_hours` | `true` | sloupce žebříčku |
| `top.hide_minor_info` | `true` | u registrovaných pod 18 let skrýt ostatním věk a pohlaví |
| `info_extra` | `array()` | vlastní řádky na konec `/info` |

### Databáze
Pořadí, ve kterém chat hledá údaje:
1. `db` v `chat/config.php`, je-li vyplněné `name`.
2. Jinak soubor `db_file` (výchozí `config.php` o složku výš) a v něm konstanty `DB_HOSTNAME`,
   `DB_USERNAME`, `DB_PASSWORD`, `DB_DATABASE`, případně `DB_PREFIX` (takto je má OpenCart).

Tabulka se jmenuje `<prefix>javachat`, výchozí **`oc_javachat`**, a vytvoří se sama.
Doporučená je samostatná databáze s vlastním uživatelem, aby chat neměl přístup k datům e-shopu.

**Moderátor z `moderators`:** přezdívku si nejdřív zaregistrujte sami a až potom ji zapište do configu.
Jinak ji může zaregistrovat někdo jiný a získá práva moderátora.

## 5. Ovládání pro uživatele
- **Vstup:** přezdívka (2–20 znaků: písmena, čísla, mezera, `-`, `_`), nepovinně věk a pohlaví.
- **Psaní:** text se ostatním ukazuje průběžně. **Enter** nebo ➤ ho odešle, **Esc** rozepsaný text zahodí.
- **Příkazy** začínají `/` a během psaní se ostatním neukazují.
- **Seznam vpravo:** lidé v místnosti (`@` = moderátor), dole místnosti s počtem lidí.
  Klepnutí na jméno ukáže informace, klepnutí na místnost do ní přepne.
- **Mobil:** rozepsaný text ostatních je v pruhu nad psaním; seznam otevře horní lišta.

## 6. Příkazy

### Pro všechny
| Příkaz | Funkce |
|---|---|
| `/help [příkaz]`, `/?` | nápověda |
| `/info` | pravidla a limity |
| `/nick <jméno>` | změna přezdívky (jen hosté) |
| `/me <akce>` | akce ve 3. osobě |
| `/msg <nick> <text>` | soukromá zpráva; `/msg "Jan Novák" ahoj` |
| `/join <#místnost>` | vstup do místnosti nebo její založení |
| `/part` | návrat do Haly |
| `/topic [text]` | zobrazí nebo nastaví téma (v Hale mění jen moderátor) |
| `/who`, `/names` | kdo je v místnosti |
| `/whois <nick>` | detail uživatele |
| `/stats <nick>` | statistiky registrovaného |
| `/top` | odkaz na žebříček |
| `/away [důvod]` | nepřítomnost; znovu bez důvodu ji zruší |
| `/live on\|off` | živé psaní; při `off` ostatní vidí jen „píše…“ |
| `/clear` | smaže vaši obrazovku |

### Jen pro registrované
| Příkaz | Funkce |
|---|---|
| `/stats` | vlastní statistiky |
| `/profil` | zobrazí profil |
| `/profil vek 30` | nastaví věk |
| `/profil pohlavi M` (nebo `F`) | nastaví pohlaví |
| `/profil omne <text>` | text o sobě, nejvýš 200 znaků |
| `/profil skryt vek\|pohlavi\|zebricek` | skryje údaj, nebo vás vyřadí ze žebříčku |
| `/profil ukaz vek\|pohlavi\|zebricek` | znovu zobrazí |
| `/export` | uloží konverzaci z obrazovky bez soukromých zpráv |
| `/export vse` | totéž se soukromými zprávami |
| `/export ucet` | uloží vaše údaje a statistiky (JSON) |
| `/heslo <staré> <nové>` | změna hesla |
| `/zrusitucet <heslo>` | smaže účet i statistiky |

### Pro moderátory
| Příkaz | Funkce |
|---|---|
| `/op <heslo>` | získání práv moderátora (heslem z configu) |
| `/kick <nick> [důvod]` | vyhodí |
| `/mute <nick> [minuty]` | umlčí, výchozí 5 minut, nejvýš 1440 |
| `/ban <nick>` | vyhodí a zablokuje IP adresu |
| `/resetheslo <nick> <nové>` | nastaví uživateli nové heslo |

## 7. Registrace, profil, statistiky
- Registrace je **volitelná**: na přihlašovací obrazovce zadejte heslo (8–72 znaků) a zaškrtněte registraci.
- Registrovanou přezdívku nikdo bez hesla nepoužije a během přihlášení se nemění.
- `/heslo` a `/zrusitucet` neumí heslo s mezerou. Heslo proto volte bez mezer.
- Zapomenuté heslo řeší moderátor přes `/resetheslo`. E-maily se nesbírají.
- Měří se **čas online** (i s kartou na pozadí), počet odeslaných zpráv v místnostech, počet přihlášení,
  datum registrace a poslední návštěvy. Do databáze se zapisuje zhruba po minutě.
- Hostům se statistiky nepočítají.

## 8. Žebříček a export
**Žebříček** (`chat/top.php`) je veřejný, řadí registrované podle celých hodin, po deseti ve skupině.
Kdo dal `/profil skryt zebricek` nebo nemá žádný čas, v něm není.

**Export konverzace** uloží to, co máte na obrazovce (nejvýš posledních 500 řádků od přihlášení nebo `/clear`),
včetně hlášek a všech místností, které jste během té doby navštívili. Rozepsané řádky v něm nejsou.

## 9. Moderování
- Moderátorem se stanete přes `/op heslo`, nebo automaticky díky `moderators`.
- Práva z `/op` platí do odhlášení.
- Moderátora nelze vyhodit, umlčet ani zablokovat.
- Umlčený nemůže psát do místnosti, posílat soukromé zprávy, měnit přezdívku, téma ani místnost.
  Umlčení i zákaz se váží na aktuální připojení, respektive IP adresu: umlčený se může pokusit přihlásit znovu
  a zákaz lze obejít změnou IP adresy.
- Zákaz z IP adresy platí pro všechny, kdo ji sdílejí.

## 10. Limity a uchovávání dat

| Položka | Hodnota |
|---|---|
| Délka zprávy | 500 znaků |
| Zprávy | 6 za 5 sekund |
| Většina příkazů | 6 za 5 sekund (zvlášť se nepočítají `/help`, `/info`, `/who` a zásahy moderátora) |
| Místnosti | 30 včetně Haly |
| Odpojení bez kontaktu | 75 sekund (`TIMEOUT` v `api.php`, v sekundách) |
| Špatné heslo | 5 pokusů za 15 minut na IP (zvlášť pro `/op` a pro přihlášení) |
| Registrace | 3 za hodinu z jedné IP |

- Místnost (kromě Haly) zanikne i s tématem a zprávami, když ji opustí poslední člověk.
- Nově příchozí starší zprávy nevidí. Po obnovení stránky je okno prázdné.
- `data/state.php`: přihlášení uživatelé a jejich IP, posledních 200 událostí každé místnosti,
  posledních 200 osobních událostí každého uživatele (i soukromé zprávy), rozepsané texty,
  zákazy a pokusy o přihlášení.
- Databáze: přezdívka, otisk hesla, věk, pohlaví, text o sobě, nastavení soukromí a statistiky.

## 11. Bezpečnost a soukromí
**Ošetřeno:**
- dotazy do databáze jsou parametrizované (SQL injection),
- text se vkládá jen jako text (XSS),
- hesla se ukládají jako otisk (`password_hash`),
- omezený počet pokusů o heslo, zpráv a lidí z jedné IP,
- soubor se stavem se z webu nezobrazí,
- požadavky s cizím původem (`Origin`) se odmítají.

**Neošetřeno:**
- zahlcení serveru velkým množstvím dotazů (DDoS),
- vydávání se za neregistrovaného uživatele,
- nezávislý bezpečnostní test neproběhl.

**Soukromí:** věk a pohlaví **hosta** se ostatním ukazují tak, jak je zadá, i u nezletilých.
Skrývání podle `hide_minor_info` platí jen pro registrované. U veřejného provozu doplňte do `info_extra`
provozovatele a kontakt a zvažte věkovou hranici a zásady zpracování osobních údajů.

## 12. Technický popis
Prohlížeč se opakovaně ptá serveru (`POST api.php`, JSON):
- po 0,4 s během aktivity, po 1,5 s v klidu, po 5 s na pozadí,
- rozepsaný text se posílá nejvýš zhruba třikrát za sekundu.

| `a` | Vstup | Odpověď |
|---|---|---|
| `hello` | `nick`, `age`, `sex`, `pass`, `register` | `token`, `since` |
| `sync` | `token`, `since`, `msgs[{seq,text}]`, `draft`, `typing` | `events`, `drafts`, `users`, `rooms`, `room`, `you`, `live`, `seq` |
| `bye` | `token` | `ok` |

- `seq` brání zdvojení zprávy po výpadku spojení.
- Stav je v jednom souboru pod zámkem (`flock`); při větším provozu se z toho stane úzké hrdlo.
- Každý otevřený chat zatěžuje hosting zhruba 1–3 dotazy za sekundu.

## 13. Správa a údržba
| Úkon | Jak |
|---|---|
| Zrušit všechny zákazy | smazat `data/state.php` (odhlásí i připojené a smaže zprávy) |
| Vymazat zprávy ze serveru | totéž |
| Záloha účtů | export tabulky `oc_javachat` (např. v phpMyAdmin) |
| Znovu vytvořit tabulku | smazat `data/db_ready` |
| Vypnout chat | přejmenovat nebo smazat složku `chat/` |

## 14. Řešení potíží
| Projev | Příčina a řešení |
|---|---|
| „Nelze zapisovat do složky data/“ | nastavte `data/` práva 755, případně 775 |
| „Databáze není dostupná“ | údaje v configu, práva uživatele, rozšíření `pdo_mysql`; podrobnost je v error logu PHP |
| „Registrace tu není zapnutá“ | chat nenašel databázové údaje, viz kapitola 4 |
| „Z tvé adresy už je připojeno příliš mnoho lidí“ | zvyšte `max_per_ip` |
| „Tuto přezdívku už někdo používá“ po výpadku | počkejte 75 sekund |
| Otevírá se stará verze | smažte `chat/index.html` a obnovte stránku |
| Chat se přestal načítat, web je pomalý | hosting mohl omezit časté dotazy, snižte `max_users` |

## 15. Co zatím chybí
Dělené zobrazení ve stylu `talk`, trvalá historie na serveru, soukromé a stálé místnosti,
moderované debaty, administrační okno, mazání zpráv moderátorem, přepínání vzhledu.

Starší Node.js verze (`javachat.zip`) nemá registrace, statistiky, žebříček, export ani pozdější
bezpečnostní úpravy. Tato dokumentace popisuje jen PHP verzi.

## Licence
MIT, viz soubor `LICENSE`.
