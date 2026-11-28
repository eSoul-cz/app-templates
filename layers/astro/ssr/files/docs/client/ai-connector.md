# Jak si připojit Claude nebo ChatGPT k webu {{název projektu}}

S připojeným AI asistentem můžete s webem pracovat běžnou řečí, například:

- „Vypiš mi všechna přesměrování starých adres.“
- „Navrhni přesměrování ze staré adresy /o-nas na /about.“
- „Které návrhy změn ještě čekají na mé schválení?“

Asistent nikdy nic nezveřejní a nezmění živý web. Každou změnu, která by se na webu projevila, uloží jako **návrh**, který v administraci uvidíte a sami ho **použijete** nebo **zahodíte**. Web se změní až ve chvíli, kdy návrh použijete.

## Co budete potřebovat

- svůj účet správce do administrace webu,
- adresu konektoru: **`https://{{doména webu}}/mcp`**,
- Claude (claude.ai nebo aplikace Claude) nebo ChatGPT. Vlastní konektory nemusí být dostupné ve všech tarifech, aktuální podmínky najdete u poskytovatele.

Konektor je ve výchozím stavu **vypnutý**. Zapíná ho vývojář nastavením `AI_CONNECTOR_ENABLED=true` na prostředí, kde má běžet.

## Claude

1. Otevřete **Nastavení → Konektory** a zvolte **Přidat vlastní konektor**.
2. Zadejte název (např. „{{název projektu}}“) a adresu konektoru.
3. Klikněte na **Připojit**. Otevře se přihlašovací stránka administrace: přihlaste se a na další stránce potvrďte přístup (tlačítko **Povolit**).
4. V novém rozhovoru konektor zapněte v nabídce nástrojů.

Ve firemním účtu (Team, Enterprise) přidává konektor správce organizace.

## ChatGPT

1. Otevřete **Nastavení → Aplikace a konektory** a vytvořte nový konektor.
2. Zadejte adresu konektoru a jako způsob přihlášení zvolte OAuth.
3. Přihlaste se do administrace a potvrďte přístup.

## Co asistent může a nemůže

| Může                                                                                                                                                                                     | Nemůže                                                                             |
| ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------- |
| zjistit, pod kterým správcem pracuje a jaká oprávnění připojení má                                                                                                                       | **změnit živý web**: změna se projeví až poté, co ji v administraci sami použijete |
| vypsat přesměrování starých adres (stará adresa, odpověď 301 nebo 410, nová adresa, počet použití)                                                                                       | přesměrování **smazat** ani trvale odstranit jakákoli data                         |
| vypsat návrhy, které čekají na vaše schválení                                                                                                                                            | **použít** návrh: to smíte jen vy v administraci                                   |
| **navrhnout** nové přesměrování nebo změnu existujícího; návrh se zkontroluje stejnými pravidly jako formulář v administraci (adresa webu, žádné řetězení ani smyčka, žádná cizí adresa) | měnit nastavení webu, správce, hesla a přihlášení                                  |
| nahradit svůj dřívější návrh novým                                                                                                                                                       | měnit kód, šablony nebo nasazení aplikace                                          |

Pokud asistent při připojení výslovně nepožádá o oprávnění k návrhům, dostane jen **čtení**: návrhy změn pak ukládat nemůže, dokud se konektor nepřipojí znovu s tímto oprávněním (na potvrzovací stránce uvidíte, co se povoluje).

Asistent pracuje pod vaším účtem správce. Každou jeho akci aplikace zaznamená (kdo, který asistent, jaký nástroj, kdy a s jakým výsledkem; hesla a tajné hodnoty se do záznamu neukládají) a asistent smí nejvýše 60 volání za minutu.

## Jak vypadá práce

1. Požádejte asistenta o změnu. Uloží **návrh**; živý web se nezmění.
2. V administraci otevřete **Připojení asistenti**. V části **Návrhy asistentů čekající na schválení** uvidíte, co asistent navrhuje.
3. Návrh **Použijte** (přesměrování se uloží stejně, jako byste ho zadali sami) nebo **Zahoďte**. Při použití se návrh znovu zkontroluje: pokud se mezitím změnilo přesměrování, kterého se týká, použít ho nepůjde a zahodíte ho.

## Odpojení

Přístup zrušíte v administraci v sekci **Připojení asistenti** tlačítkem **Odpojit**, nebo odebráním konektoru v Claude či ChatGPT. Odpojení platí okamžitě a ruší i obnovovací přístup. Přístup asistentů zanikne také při změně hesla správce.

## Kam putují data

Obsah, který asistent přečte (přesměrování, návrhy), odchází k vašemu poskytovateli AI (Anthropic, OpenAI) a řídí se vašimi podmínkami u něj. Asistent vidí jen to, co v administraci vidíte vy. Nástroje nevracejí osobní údaje návštěvníků webu; správcem osobních údajů správců administrace, které asistent zmíní (e-mail přihlášeného správce), je {{správce údajů}}.
