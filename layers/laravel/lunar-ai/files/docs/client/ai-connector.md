# Jak si připojit Claude nebo ChatGPT k e-shopu {{název projektu}}

S připojeným AI asistentem můžete připravovat produkty a upravovat katalog běžnou řečí, například:

- „Vytvoř koncept produktu Zimní bunda s popisem, který ti pošlu, a fotkou, kterou přikládám.“
- „Přepiš popis produktu Letní čepice, aby byl kratší, a doplň SEO titulek.“
- „Navrhni snížení ceny všech variant produktu Batoh o 10 %.“
- „Které produkty mají málo kusů skladem? Navrhni nový stav podle tohoto seznamu.“

Asistent **nikdy nezmění to, co vidí zákazníci v e-shopu**. Nový produkt vytvoří jako koncept (stav „koncept“, v obchodě není vidět). Každou změnu produktu, který už je v obchodě, jeho ceny nebo skladu uloží jako **změnu ke schválení**; do e-shopu se dostane teprve ve chvíli, kdy ji v administraci sami schválíte.

## Co budete potřebovat

- svůj účet do administrace e-shopu (zaměstnanec s oprávněním ke správě produktů),
- adresu konektoru: **`https://{{doména e-shopu}}/mcp`**,
- Claude (claude.ai nebo aplikace Claude) nebo ChatGPT. Vlastní konektory nemusí být dostupné ve všech tarifech, aktuální podmínky najdete u poskytovatele.

## Claude

1. Otevřete **Nastavení → Konektory** a zvolte **Přidat vlastní konektor**.
2. Zadejte název (např. „{{název projektu}}“) a adresu konektoru.
3. Klikněte na **Připojit**. Otevře se přihlášení do administrace e-shopu: přihlaste se a potvrďte přístup.
4. V novém rozhovoru konektor zapněte v nabídce nástrojů.

Ve firemním účtu (Team, Enterprise) přidává konektor správce organizace.

## ChatGPT

1. Otevřete **Nastavení → Aplikace a konektory** a vytvořte nový konektor.
2. Zadejte adresu konektoru a jako způsob přihlášení zvolte OAuth.
3. Přihlaste se do administrace e-shopu a potvrďte přístup.

## Co asistent může a nemůže

| Může | Nemůže |
|---|---|
| zjistit, pod kterým uživatelem pracuje a jaká oprávnění připojení má | změnit cokoli, co zákazníci v e-shopu vidí, bez vašeho schválení v administraci |
| vypsat produkty (název, stav, počet variant) a přečíst jeden produkt: texty, SEO, varianty s kódem (SKU), cenou a skladem, obrázky a čekající změnu | **schválit** změnu, publikovat koncept ani skrýt či smazat produkt, variantu nebo kolekci |
| vypsat kolekce | číst nebo měnit **objednávky, zákazníky, košíky, slevy, platby, dopravu** ani **nastavení** obchodu |
| vytvořit nový produkt, vždy jako **koncept** | spravovat zaměstnance, role a oprávnění |
| navrhnout změnu textů, SEO a zařazení do kolekcí produktu v obchodě (ke schválení) | měnit kód, šablony nebo nasazení aplikace |
| navrhnout novou cenu varianty (v haléřích, vždy větší než nula) a nový stav skladu (celé číslo, nula a víc); ve změně uvidíte starou i novou hodnotu | trvale mazat jakákoli data |
| nahrát obrázek (PNG, JPG, WebP nebo AVIF, nejvýše 10 MB, nejvýše 8000 × 8000 px; jen soubor, který jí pošlete, ne z internetu) ke konceptu nebo ke změně ke schválení | stáhnout obrázek z internetu |
| vypsat změny čekající na schválení | cokoli, k čemu nemáte oprávnění vy |

Asistent pracuje pod vaším účtem a má jen vaše oprávnění. Každou jeho akci aplikace zaznamená (kdo, který asistent, jaký nástroj, kdy a s jakým výsledkem; hesla a tajné hodnoty se do záznamu neukládají).

## Schvalování v administraci

1. Požádejte asistenta o změnu. Koncept nového produktu najdete v **Katalog → Produkty** ve stavu „Koncept“. Změny stávajících produktů, cen a skladu najdete v **Změny od asistenta ke schválení**.
2. U každé změny vidíte produkt, kdo asistenta připojil, a u ceny a skladu starou a novou hodnotu. Zvolte **Schválit**, nebo **Zahodit**.
3. **Schválit** přenese změnu do produktu a zaznamená, kdo ji schválil. Zahozená změna nic nezmění. Cena a sklad se po schválení znovu porovnají s tím, co je v obchodě: změnila-li se mezitím, změna se neprovede a asistent ji musí navrhnout znovu.
4. Koncept produktu sami zveřejníte v administraci v produktu (stav „Publikováno“); asistent to nedokáže.

## Odpojení

Přístup zrušíte v administraci v sekci **Připojení asistenti**, nebo odebráním konektoru v Claude či ChatGPT. Odpojení platí okamžitě.

## Kam putují data

Údaje o produktech (názvy, texty, ceny, sklad, obrázky), které asistent přečte, a obrázky, které mu pošlete, odchází k vašemu poskytovateli AI (Anthropic, OpenAI) a řídí se vašimi podmínkami u něj. Nástroje **nevracejí osobní údaje zákazníků** (objednávky, zákazníky ani košíky asistent nevidí); správcem osobních údajů zaměstnanců, které asistent zmíní (jméno přihlášeného uživatele), je {{správce údajů}}.
