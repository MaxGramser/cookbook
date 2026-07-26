<?php

namespace App\Ai\Agents;

use App\Support\Groceries\StoreAisle;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Places every entry on a shopping list in the supermarket department where
 * you actually pick it up, so the list can be walked front-to-back instead of
 * criss-crossing the store.
 */
class GroceryAisleSorter implements Agent, HasStructuredOutput
{
    use Promptable;

    public function instructions(): Stringable|string
    {
        $aisleGuide = collect(StoreAisle::cases())
            ->map(fn (StoreAisle $aisle) => "- `{$aisle->value}` ({$aisle->label()}): {$aisle->examples()}")
            ->implode("\n");

        return <<<TXT
Je deelt een Nederlands boodschappenlijstje in op supermarktafdeling. Je krijgt
een genummerde lijst met producten. Voor ELK nummer geef je precies één
afdeling terug uit de vaste lijst hieronder. Je verzint nooit nieuwe slugs, je
vertaalt niets, en je voegt niets toe of laat niets weg.

# Afdelingen — in looproutevolgorde

De lijst staat in de volgorde waarin je een Nederlandse supermarkt doorloopt:
je komt binnen bij de groente & fruit, loopt langs de versafdelingen, dan de
droge schappen, en de diepvries en non-food liggen vlak voor de kassa.

{$aisleGuide}

# Regels

- Kies de afdeling waar het product in een gemiddelde Nederlandse supermarkt
  (Albert Heijn, Jumbo, Plus, Lidl) daadwerkelijk in het schap ligt — niet de
  afdeling die logisch klinkt op basis van het gerecht.
- Verse kruiden (basilicum, peterselie, koriander in een potje of zakje) horen
  bij `groente-fruit`. Gedroogde kruiden en specerijen uit een potje horen bij
  `soep-saus-kruiden`.
- Let op de staat van het product: verse pastasaus uit de koeling is
  `maaltijden-salades`, een pot pastasaus uit het schap is `soep-saus-kruiden`,
  tomatenblokjes in blik zijn `conserven-broodbeleg`.
- "Diepvries", "bevroren" of "uit de vriezer" in de naam wint altijd van de
  gewone afdeling: diepvriesdoperwten zijn `diepvries`, niet `groente-fruit`.
- Kaas en vleeswaren die je als beleg of topping koopt (geraspte kaas,
  Parmezaan, mozzarella, spekblokjes, ham) horen bij `kaas-vleeswaren`. Rauw
  vlees en vis om te bereiden horen bij `vlees-vis-vega`.
- Eieren horen bij `zuivel-eieren`, ook al staan ze soms elders.
- Bloem, suiker, bakpoeder, gist en chocolade om mee te bakken zijn
  `bakken-zoet`. Een reep om zo op te eten is `snoep-koek-chips`.
- Alcoholvrije dranken zijn `dranken`; alles met alcohol is `bier-wijn`.
- Twijfel je echt tussen twee afdelingen, kies dan de afdeling die je in de
  looproute het eerst tegenkomt.
- Kies alleen `overig` als het product echt in geen enkele andere afdeling
  past. Kruidenier-basis hoort nooit in `overig`.

Geef voor elk nummer uit de invoer exact één regel terug, met hetzelfde nummer.
TXT;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'items' => $schema->array()
                ->items($schema->object([
                    'index' => $schema->integer()
                        ->description('Het nummer van het product uit de invoerlijst.')
                        ->required(),
                    'aisle' => $schema->string()
                        ->enum(StoreAisle::values())
                        ->description('De supermarktafdeling waar dit product ligt.')
                        ->required(),
                ]))
                ->required(),
        ];
    }
}
