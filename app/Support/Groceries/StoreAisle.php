<?php

namespace App\Support\Groceries;

/**
 * The departments of a typical Dutch supermarket, in the order you walk past
 * them. Nederlandse supermarkten (AH, Jumbo, Plus, Lidl, ...) hanteren vrijwel
 * allemaal dezelfde looproute: je komt binnen bij de groente & fruit, loopt
 * langs de versafdelingen, dan door de droge schappen, en de diepvries plus
 * non-food zitten aan het eind — vlak voor de kassa.
 *
 * Case order IS the walking order; `sortIndex()` derives from it.
 */
enum StoreAisle: string
{
    case GroenteFruit = 'groente-fruit';

    case BroodBanket = 'brood-banket';

    case KaasVleeswaren = 'kaas-vleeswaren';

    case VleesVisVega = 'vlees-vis-vega';

    case ZuivelEieren = 'zuivel-eieren';

    case MaaltijdenSalades = 'maaltijden-salades';

    case PastaRijstWereldkeuken = 'pasta-rijst-wereldkeuken';

    case SoepSausKruiden = 'soep-saus-kruiden';

    case ConservenBroodbeleg = 'conserven-broodbeleg';

    case BakkenZoet = 'bakken-zoet';

    case SnoepKoekChips = 'snoep-koek-chips';

    case Dranken = 'dranken';

    case BierWijn = 'bier-wijn';

    case Diepvries = 'diepvries';

    case Huishouden = 'huishouden';

    case Verzorging = 'verzorging';

    case Overig = 'overig';

    /**
     * The Dutch shelf label shown above the group in the UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::GroenteFruit => 'Groente & fruit',
            self::BroodBanket => 'Brood & banket',
            self::KaasVleeswaren => 'Kaas & vleeswaren',
            self::VleesVisVega => 'Vlees, vis & vega',
            self::ZuivelEieren => 'Zuivel & eieren',
            self::MaaltijdenSalades => 'Verse maaltijden & salades',
            self::PastaRijstWereldkeuken => 'Pasta, rijst & wereldkeuken',
            self::SoepSausKruiden => 'Soep, saus, kruiden & olie',
            self::ConservenBroodbeleg => 'Conserven, ontbijt & broodbeleg',
            self::BakkenZoet => 'Bakproducten & zoet beleg',
            self::SnoepKoekChips => 'Snoep, koek & chips',
            self::Dranken => 'Frisdrank, sap, koffie & thee',
            self::BierWijn => 'Bier, wijn & gedistilleerd',
            self::Diepvries => 'Diepvries',
            self::Huishouden => 'Huishouden & schoonmaak',
            self::Verzorging => 'Persoonlijke verzorging',
            self::Overig => 'Overig',
        };
    }

    /**
     * Examples fed to the LLM so it can place an ingredient without guessing.
     */
    public function examples(): string
    {
        return match ($this) {
            self::GroenteFruit => 'ui, knoflook, aardappel, tomaat, paprika, sla, citroen, appel, verse kruiden (basilicum, peterselie), champignons, avocado',
            self::BroodBanket => 'brood, stokbrood, pistolets, wraps, tortilla, croissants, beschuit, paneermeel',
            self::KaasVleeswaren => 'geraspte kaas, Parmezaanse kaas, mozzarella, feta, ham, salami, spek, pancetta, chorizo',
            self::VleesVisVega => 'kipfilet, gehakt, biefstuk, varkenshaas, zalm, garnalen, witvis, tofu, tempeh, vegaburgers',
            self::ZuivelEieren => 'melk, room, slagroom, crème fraîche, yoghurt, kwark, boter, eieren, roomkaas',
            self::MaaltijdenSalades => 'verse pasta, verse soep, kant-en-klare maaltijd, maaltijdsalade, hummus, tzatziki, verse pastasaus uit de koeling',
            self::PastaRijstWereldkeuken => 'spaghetti, penne, rijst, couscous, noedels, sojasaus, kokosmelk, curry paste, tortillachips, taco shells',
            self::SoepSausKruiden => 'olijfolie, zonnebloemolie, azijn, bouillonblokjes, gedroogde kruiden, peper, zout, paprikapoeder, ketjap, mosterd, mayonaise, ketchup',
            self::ConservenBroodbeleg => 'tomatenblik, tomatenpuree, kikkererwten, bonen in blik, tonijn in blik, olijven, pindakaas, jam, hagelslag, ontbijtgranen, muesli',
            self::BakkenZoet => 'bloem, suiker, bakpoeder, gist, vanille-extract, cacao, chocolade, honing, stroop, amandelmeel',
            self::SnoepKoekChips => 'chips, nootjes, zoutjes, koekjes, snoep, chocoladereep, popcorn',
            self::Dranken => 'water, frisdrank, sinaasappelsap, koffie, thee, limonade',
            self::BierWijn => 'bier, witte wijn, rode wijn, prosecco, sherry, rum, wodka',
            self::Diepvries => 'diepvriesgroenten, diepvriesfriet, ijs, diepvriespizza, bladerdeeg, diepvriesfruit',
            self::Huishouden => 'afwasmiddel, vuilniszakken, aluminiumfolie, bakpapier, keukenrol, schoonmaakmiddel',
            self::Verzorging => 'tandpasta, shampoo, zeep, deodorant',
            self::Overig => 'alles wat nergens anders past',
        };
    }

    /**
     * Position in the walking route — lower means earlier in the store.
     */
    public function sortIndex(): int
    {
        return array_search($this, self::cases(), true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $aisle) => $aisle->value, self::cases());
    }

    /**
     * @return list<array{slug: string, label: string}>
     */
    public static function toArray(): array
    {
        return array_map(fn (self $aisle) => [
            'slug' => $aisle->value,
            'label' => $aisle->label(),
        ], self::cases());
    }

    /**
     * Resolve a slug the LLM returned, falling back to `Overig` for anything
     * unrecognised so an odd answer never drops an item off the list.
     */
    public static function fromSlug(mixed $slug): self
    {
        if (! is_string($slug)) {
            return self::Overig;
        }

        return self::tryFrom(trim($slug)) ?? self::Overig;
    }
}
