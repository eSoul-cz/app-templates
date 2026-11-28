# Web {{název projektu}} a váš AI asistent (Claude, ChatGPT)

Web {{název projektu}} je statický: je to hotová sada stránek bez serveru a bez přihlášení. Proto nemá „konektor“, ke kterému byste se připojovali. Váš AI asistent (Claude, ChatGPT) si web **jen čte**, stejně jako ho čte návštěvník nebo vyhledávač, a **nic na něm nemůže změnit**.

## Co asistent může

- Přečíst veřejné stránky webu. Stačí mu dát adresu stránky (například „Shrň mi, co nabízíme na {{doména webu}}.“) nebo adresu celého webu.
- Najít přehled stránek v souboru **`https://{{doména webu}}/llms.txt`**: je to seznam stránek webu s jednovětým popisem, který je určený právě pro AI asistenty a vytváří se automaticky při každém sestavení webu. Stránka, kterou nemáte zveřejněnou nebo má zákaz indexování, v něm není.
- Pomoci s texty, které mu vložíte do rozhovoru: zkontrolovat překlepy, navrhnout kratší nebo lépe čitelný text, připravit podklady pro změnu. Výsledek pak předáte nám.

Asistent vidí jen to, co vidí návštěvník webu. Nevidí nic z provozu webu ani žádné osobní údaje, protože je web neukládá.

## Co asistent nemůže

- Změnit text, obrázky nebo jakoukoli jinou část webu. Web nemá administraci ani rozhraní, přes které by to šlo.
- Nic zveřejnit ani smazat.
- Přečíst, co není veřejné (nezveřejněné stránky, interní dokumenty, přihlašovací údaje).
- Spolehlivě znát stav webu v reálném čase: čte tu podobu, která je právě nasazená. Po změně webu se nová podoba objeví až po jeho nasazení.

## Jak změnit obsah webu

Obsah webu je součástí jeho zdrojového kódu, mění se proto prostřednictvím nás. Napište nám, co chcete změnit (můžete rovnou vložit text, který vám navrhl asistent); změnu zkontrolujeme, otestujeme a nasadíme. Chcete-li web upravovat sami a případně i přes AI asistenta, domluvte si s námi web s redakčním systémem.

## Kam putují data

Obsah stránek, který asistent přečte, a text, který mu sami vložíte, odchází k vašemu poskytovateli AI (Anthropic, OpenAI) a řídí se vašimi podmínkami u něj. Web žádný údaj o vaší komunikaci s asistentem nezíská.
