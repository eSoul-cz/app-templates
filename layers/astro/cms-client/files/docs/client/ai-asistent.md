# Web {{název projektu}} a váš AI asistent (Claude, ChatGPT)

Veřejný web {{název projektu}} je statický: je to hotová sada stránek bez serveru a bez přihlášení. Váš AI asistent (Claude, ChatGPT) si ho proto **jen čte**, stejně jako návštěvník nebo vyhledávač, a **sám na webu nic nezmění**. Obsah webu se upravuje v administraci redakčního systému a tam se k asistentovi připojuje jeho vlastní konektor, který je popsaný níže.

## Jak asistent čte web

- Veřejné stránky přečte, když mu dáte jejich adresu (například „Shrň mi, co nabízíme na {{doména webu}}.“).
- Přehled stránek najde v souboru **`https://{{doména webu}}/llms.txt`**: seznam stránek webu s jednovětým popisem, určený pro AI asistenty. Vytváří se automaticky při každém sestavení webu z aktuálního obsahu redakčního systému.
- Každá stránka má i **verzi v Markdownu**, která se pro asistenta čte snáz: úvodní stránka je na `https://{{doména webu}}/index.md`, ostatní na `https://{{doména webu}}/<adresa-stránky>.md`. Stránka se zákazem indexování ji nemá a není ani v `llms.txt`.

Asistent vidí jen to, co vidí návštěvník webu. Čte stav, který je právě nasazený: změna z administrace se na webu (a tedy i v tom, co asistent čte) objeví až po **Publikovat web**.

## Co asistent čtením nemůže

- Změnit text, obrázky ani jakoukoli jinou část webu.
- Přečíst, co není zveřejněné (rozpracované stránky, návrhy, odeslané zprávy z formulářů).
- Nic zveřejnit ani smazat.

## Úpravy obsahu: administrace a její AI konektor

Obsah webu se mění v administraci redakčního systému, ne na webu samotném. Chcete-li, aby vám s úpravami pomáhal asistent, připojte ho ke **konektoru administrace** na adrese **`https://{{doména administrace}}/mcp`**. Připojení, to, co asistent smí a nesmí (vždy jen nezveřejněné návrhy, které schválíte vy, a nikdy zveřejnění webu, mazání ani změna uživatelů), a zrušení přístupu jsou popsané v samostatném návodu redakčního systému, `docs/client/ai-connector.md` v jeho repozitáři.

Stručně: asistenta připojíte svým účtem do administrace, pracuje s vašimi oprávněními, změny zveřejněných stránek ukládá jako návrh k vašemu schválení a web se změní až po vašem stisku **Publikovat web**.

## Kam putují data

Obsah stránek, který asistent přečte, a text, který mu sami vložíte, odchází k vašemu poskytovateli AI (Anthropic, OpenAI) a řídí se vašimi podmínkami u něj. Veřejný web žádný údaj o vaší komunikaci s asistentem nezíská.
