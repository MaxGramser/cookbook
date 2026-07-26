<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    Bike,
    Check,
    ChefHat,
    Home,
    LoaderCircle,
    Plus,
    ShoppingBasket,
    Sparkles,
    Store,
    Trash2,
    UtensilsCrossed,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import GrocerySessionController from '@/actions/App/Http/Controllers/GrocerySessionController';
import { groupBySection } from '@/lib/sections';
import { formatQuantity } from '@/lib/units';
import { index as recipesIndex, show as showRecipe } from '@/routes/recipes';
import { show as showShortlist } from '@/routes/shortlists';
import type {
    GrocerySessionDetail,
    RecipeIngredient,
    StoreAisle,
} from '@/types/recipes';

const props = defineProps<{
    session: GrocerySessionDetail;
    storeAisles: StoreAisle[];
}>();

type CheckPhase = 'home' | 'shopping';

/**
 * A single tickable line on the list — either an ingredient from one of the
 * recipes, or a one-off extra. Normalising both into one shape lets the
 * recipe view and the store-route view share the same behaviour.
 */
type ListEntry = {
    key: string;
    kind: 'ingredient' | 'extra';
    id: number;
    name: string;
    amount: string;
    aisle: string | null;
    recipeTitle: string | null;
};

const checkedIngredients = ref<Map<number, CheckPhase>>(
    new Map(props.session.checks.map((c) => [c.id, c.phase])),
);

const checkedItems = ref<Map<number, CheckPhase>>(
    new Map(
        props.session.items
            .filter((item) => item.checked)
            .map((item) => [item.id, item.phase ?? props.session.phase]),
    ),
);

const phase = computed<CheckPhase>(() => props.session.phase);
const isShopping = computed<boolean>(() => phase.value === 'shopping');

const isShortlist = computed<boolean>(
    () => props.session.subject_type === 'shortlist',
);

const isSortedByAisle = computed<boolean>(
    () => props.session.is_sorted_by_aisle,
);

type ViewMode = 'recipe' | 'aisle';

/**
 * The store route is what you want once you are actually walking around, so
 * that view leads as soon as the list has been sorted.
 */
const viewMode = ref<ViewMode>(
    isShopping.value && isSortedByAisle.value ? 'aisle' : 'recipe',
);

const showsAisleView = computed<boolean>(
    () => viewMode.value === 'aisle' && isSortedByAisle.value,
);

const isSorting = ref<boolean>(false);

type RecipeBlock = {
    recipe: GrocerySessionDetail['recipes'][number];
    groups: ReturnType<typeof groupBySection<RecipeIngredient>>;
};

const recipeBlocks = computed<RecipeBlock[]>(() =>
    props.session.recipes.map((recipe) => ({
        recipe,
        groups: groupBySection(recipe.ingredients),
    })),
);

function ingredientAmount(ingredient: RecipeIngredient): string {
    return (
        formatQuantity(ingredient.quantity, ingredient.unit) ||
        ingredient.raw_text ||
        ''
    );
}

function ingredientEntry(
    ingredient: RecipeIngredient,
    recipeTitle: string | null,
): ListEntry {
    return {
        key: `ingredient-${ingredient.id}`,
        kind: 'ingredient',
        id: ingredient.id,
        name: ingredient.name,
        amount: ingredientAmount(ingredient),
        aisle: ingredient.store_aisle,
        recipeTitle,
    };
}

const extraEntries = computed<ListEntry[]>(() =>
    props.session.items.map((item) => ({
        key: `extra-${item.id}`,
        kind: 'extra',
        id: item.id,
        name: item.name,
        amount: item.quantity_text ?? '',
        aisle: item.store_aisle,
        recipeTitle: null,
    })),
);

const allEntries = computed<ListEntry[]>(() => [
    ...props.session.recipes.flatMap((recipe) =>
        recipe.ingredients.map((ingredient) =>
            ingredientEntry(
                ingredient,
                isShortlist.value ? recipe.title : null,
            ),
        ),
    ),
    ...extraEntries.value,
]);

type AisleGroup = { label: string; entries: ListEntry[] };

/**
 * Anything ticked off at home is already in the cupboard, so it plays no part
 * in the walking route. It gets parked in its own group at the very bottom —
 * still tickable, in case you were wrong about having it.
 */
const alreadyAtHomeEntries = computed<ListEntry[]>(() =>
    allEntries.value.filter((entry) => entryPhase(entry) === 'home'),
);

/**
 * The list regrouped into supermarket departments, in walking order. Anything
 * the classifier never got to is kept in a trailing group so no line can
 * silently disappear off the list.
 */
const aisleGroups = computed<AisleGroup[]>(() => {
    const entries = allEntries.value.filter(
        (entry) => entryPhase(entry) !== 'home',
    );

    const groups: AisleGroup[] = props.storeAisles
        .map((aisle) => ({
            label: aisle.label,
            entries: entries.filter((entry) => entry.aisle === aisle.slug),
        }))
        .filter((group) => group.entries.length > 0);

    const unsorted = entries.filter((entry) => entry.aisle === null);

    if (unsorted.length > 0) {
        groups.push({ label: 'Nog niet ingedeeld', entries: unsorted });
    }

    return groups;
});

const totalCount = computed<number>(
    () =>
        props.session.recipes.reduce(
            (acc, r) => acc + r.ingredients.length,
            0,
        ) + props.session.items.length,
);
const checkedCount = computed<number>(
    () => checkedIngredients.value.size + checkedItems.value.size,
);
const remainingCount = computed<number>(
    () => totalCount.value - checkedCount.value,
);

const progressPct = computed<number>(() => {
    if (totalCount.value === 0) {
        return 0;
    }

    return Math.round((checkedCount.value / totalCount.value) * 100);
});

const backHref = computed<string>(() =>
    isShortlist.value
        ? showShortlist(props.session.subject.id).url
        : showRecipe(props.session.subject.id).url,
);

function entryPhase(entry: ListEntry): CheckPhase | null {
    const map =
        entry.kind === 'extra' ? checkedItems.value : checkedIngredients.value;

    return map.get(entry.id) ?? null;
}

function isEntryChecked(entry: ListEntry): boolean {
    return entryPhase(entry) !== null;
}

function checkedInGroup(entries: ListEntry[]): number {
    return entries.filter((entry) => isEntryChecked(entry)).length;
}

function toggleEntry(entry: ListEntry): void {
    const next = !isEntryChecked(entry);
    const map = entry.kind === 'extra' ? checkedItems : checkedIngredients;

    if (next) {
        map.value.set(entry.id, phase.value);
    } else {
        map.value.delete(entry.id);
    }

    map.value = new Map(map.value);

    const url =
        entry.kind === 'extra'
            ? GrocerySessionController.toggleItem.url({
                  session: props.session.id,
                  item: entry.id,
              })
            : GrocerySessionController.toggleIngredient.url({
                  session: props.session.id,
                  ingredient: entry.id,
              });

    router.post(
        url,
        { checked: next },
        { preserveScroll: true, preserveState: true, only: [] },
    );
}

function toggleIngredient(ingredient: RecipeIngredient): void {
    toggleEntry(ingredientEntry(ingredient, null));
}

function blockCheckedCount(block: RecipeBlock): number {
    return block.recipe.ingredients.filter((i) =>
        checkedIngredients.value.has(i.id),
    ).length;
}

const extrasForm = useForm({ name: '', quantity_text: '' });

function addExtra(): void {
    if (extrasForm.name.trim() === '') {
        return;
    }

    extrasForm.post(GrocerySessionController.storeItem.url(props.session.id), {
        preserveScroll: true,
        onSuccess: () => extrasForm.reset(),
    });
}

function removeExtra(entry: ListEntry): void {
    router.delete(
        GrocerySessionController.destroyItem.url({
            session: props.session.id,
            item: entry.id,
        }),
        { preserveScroll: true },
    );
}

function sortByAisle(): void {
    router.post(
        GrocerySessionController.sort.url(props.session.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (isSorting.value = true),
            onFinish: () => (isSorting.value = false),
        },
    );
}

function advanceToShopping(): void {
    router.post(
        GrocerySessionController.phase.url(props.session.id),
        { phase: 'shopping' },
        { preserveScroll: false },
    );
}

function backToHome(): void {
    router.post(
        GrocerySessionController.phase.url(props.session.id),
        { phase: 'home' },
        { preserveScroll: false },
    );
}

function complete(): void {
    router.post(GrocerySessionController.complete.url(props.session.id));
}

function confirmCancel(): void {
    if (!window.confirm('Boodschappensessie afbreken?')) {
        return;
    }

    router.delete(GrocerySessionController.destroy.url(props.session.id));
}

defineOptions({
    layout: { breadcrumbs: [{ title: 'Recepten', href: recipesIndex() }] },
});
</script>

<template>
    <Head :title="`Boodschappen — ${session.subject.title}`" />

    <div class="min-h-svh bg-cream pb-32 text-ink">
        <header
            class="sticky top-0 z-30 border-b border-rule/40 bg-cream/95 backdrop-blur"
        >
            <div
                class="mx-auto flex max-w-2xl items-center justify-between gap-3 px-4 py-3"
            >
                <Link
                    :href="backHref"
                    class="inline-flex items-center gap-2 text-sm text-ink-soft transition hover:text-ink"
                >
                    <ArrowLeft class="size-4" />
                    <span
                        class="font-display line-clamp-1 max-w-[12rem] text-lg leading-tight"
                    >
                        {{ session.subject.title }}
                    </span>
                </Link>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full border border-warn/30 px-3 py-1.5 text-xs font-medium text-warn transition hover:bg-warn/5"
                    @click="confirmCancel"
                >
                    <Trash2 class="size-3.5" /> Afbreken
                </button>
            </div>
            <div class="mx-auto flex max-w-2xl items-center gap-2 px-4 pb-3">
                <div
                    :class="[
                        'flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-semibold tracking-[0.2em] uppercase transition',
                        !isShopping
                            ? 'bg-block-sky text-ink'
                            : 'bg-cream-soft text-ink-faint',
                    ]"
                >
                    <Home class="size-3.5" /> 1. Thuis
                </div>
                <span class="h-[2px] flex-1 bg-rule"></span>
                <div
                    :class="[
                        'flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-semibold tracking-[0.2em] uppercase transition',
                        isShopping
                            ? 'bg-block-lime text-ink'
                            : 'bg-cream-soft text-ink-faint',
                    ]"
                >
                    <ShoppingBasket class="size-3.5" /> 2. Winkel
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-2xl px-4 pt-5">
            <section
                v-if="!isShopping"
                class="rounded-3xl bg-block-sky p-5 md:p-6"
            >
                <div class="flex items-start gap-3">
                    <span
                        class="grid size-10 shrink-0 place-items-center rounded-full bg-ink text-cream"
                    >
                        <Home class="size-5" />
                    </span>
                    <div>
                        <h1
                            class="font-display text-2xl leading-tight md:text-3xl"
                        >
                            Welke ingrediënten heb je nog thuis?
                        </h1>
                        <p class="mt-1 text-sm leading-relaxed text-ink/80">
                            Streep af wat je al hebt staan. De rest neem je
                            straks mee uit de winkel.
                        </p>
                    </div>
                </div>
                <div class="mt-4 flex items-center gap-2">
                    <div
                        class="h-2 flex-1 overflow-hidden rounded-full bg-ink/10"
                    >
                        <div
                            class="h-full rounded-full bg-ink transition-all duration-300"
                            :style="{ width: `${progressPct}%` }"
                        ></div>
                    </div>
                    <span
                        class="font-mono text-xs font-semibold text-ink/80 tabular-nums"
                    >
                        {{ checkedCount }}/{{ totalCount }}
                    </span>
                </div>
            </section>

            <section v-else class="rounded-3xl bg-block-lime p-5 md:p-6">
                <div class="flex items-start gap-3">
                    <span
                        class="grid size-10 shrink-0 place-items-center rounded-full bg-ink text-cream"
                    >
                        <ShoppingBasket class="size-5" />
                    </span>
                    <div>
                        <h1
                            class="font-display text-2xl leading-tight md:text-3xl"
                        >
                            <span class="inline-flex items-center gap-2">
                                <Bike class="size-6" /> Onderweg & in de winkel
                            </span>
                        </h1>
                        <p class="mt-1 text-sm leading-relaxed text-ink/85">
                            Streep af zodra je iets in je mandje legt.
                            <span v-if="remainingCount > 0"
                                >Nog {{ remainingCount }} te halen.</span
                            >
                            <span v-else>Alles is binnen!</span>
                        </p>
                    </div>
                </div>
                <div class="mt-4 flex items-center gap-2">
                    <div
                        class="h-2 flex-1 overflow-hidden rounded-full bg-ink/10"
                    >
                        <div
                            class="h-full rounded-full bg-ink transition-all duration-300"
                            :style="{ width: `${progressPct}%` }"
                        ></div>
                    </div>
                    <span
                        class="font-mono text-xs font-semibold text-ink/80 tabular-nums"
                    >
                        {{ checkedCount }}/{{ totalCount }}
                    </span>
                </div>
            </section>

            <section
                v-if="totalCount > 0"
                class="mt-4 flex flex-wrap items-center gap-2 rounded-2xl bg-cream-soft px-3 py-2.5"
            >
                <template v-if="isSortedByAisle">
                    <span
                        class="mr-auto inline-flex items-center gap-1.5 text-[11px] font-semibold tracking-[0.18em] text-ink-faint uppercase"
                    >
                        <Store class="size-3.5" /> Weergave
                    </span>
                    <div
                        class="flex items-center gap-1 rounded-full bg-cream p-1"
                    >
                        <button
                            type="button"
                            :class="[
                                'rounded-full px-3 py-1.5 text-xs font-semibold transition',
                                showsAisleView
                                    ? 'bg-ink text-cream'
                                    : 'text-ink-soft hover:text-ink',
                            ]"
                            @click="viewMode = 'aisle'"
                        >
                            Winkelvolgorde
                        </button>
                        <button
                            type="button"
                            :class="[
                                'rounded-full px-3 py-1.5 text-xs font-semibold transition',
                                !showsAisleView
                                    ? 'bg-ink text-cream'
                                    : 'text-ink-soft hover:text-ink',
                            ]"
                            @click="viewMode = 'recipe'"
                        >
                            {{ isShortlist ? 'Per gerecht' : 'Per recept' }}
                        </button>
                    </div>
                </template>
                <template v-else>
                    <span
                        class="mr-auto max-w-[18rem] text-xs leading-relaxed text-ink-soft"
                    >
                        Zet de lijst op winkelvolgorde, dan loop je de winkel in
                        één ronde door.
                    </span>
                    <button
                        type="button"
                        :disabled="isSorting"
                        class="inline-flex items-center gap-1.5 rounded-full bg-ink px-3.5 py-2 text-xs font-semibold text-cream transition hover:bg-[#3A2C24] active:scale-[0.98] disabled:opacity-50"
                        @click="sortByAisle"
                    >
                        <LoaderCircle
                            v-if="isSorting"
                            class="size-3.5 animate-spin"
                        />
                        <Sparkles v-else class="size-3.5" />
                        {{
                            isSorting
                                ? 'Sorteren…'
                                : 'Sorteer op winkelvolgorde'
                        }}
                    </button>
                </template>
            </section>

            <div v-if="showsAisleView" class="mt-5 flex flex-col gap-5">
                <section
                    v-for="group in aisleGroups"
                    :key="group.label"
                    class="rounded-3xl bg-cream-soft p-5 md:p-6"
                >
                    <div class="mb-4 flex items-baseline justify-between gap-3">
                        <div class="min-w-0">
                            <p
                                class="text-[11px] font-semibold tracking-[0.2em] text-ink-faint uppercase"
                            >
                                Afdeling
                            </p>
                            <h2 class="font-display text-xl leading-tight">
                                {{ group.label }}
                            </h2>
                        </div>
                        <span
                            class="shrink-0 text-[11px] font-semibold tracking-[0.18em] text-ink-faint uppercase"
                        >
                            {{ checkedInGroup(group.entries) }}/{{
                                group.entries.length
                            }}
                        </span>
                    </div>

                    <ul class="flex flex-col gap-1.5">
                        <li v-for="entry in group.entries" :key="entry.key">
                            <div class="flex items-stretch gap-1.5">
                                <button
                                    type="button"
                                    :class="[
                                        'flex flex-1 items-center gap-3 rounded-xl border px-3 py-3 text-left text-sm transition active:scale-[0.99]',
                                        entryPhase(entry) === 'home'
                                            ? 'border-transparent bg-block-sky/70 text-ink/75'
                                            : entryPhase(entry) === 'shopping'
                                              ? 'border-transparent bg-block-lime/80 text-ink/75'
                                              : 'border-rule bg-cream text-ink hover:bg-block-cream',
                                    ]"
                                    @click="toggleEntry(entry)"
                                >
                                    <span
                                        :class="[
                                            'grid size-7 shrink-0 place-items-center rounded-full border-2 transition',
                                            isEntryChecked(entry)
                                                ? 'border-ink bg-ink text-cream'
                                                : 'border-ink/30 bg-cream',
                                        ]"
                                    >
                                        <Check
                                            v-if="isEntryChecked(entry)"
                                            class="size-4"
                                        />
                                    </span>
                                    <span class="min-w-0 flex-1 leading-snug">
                                        <span
                                            :class="
                                                isEntryChecked(entry) &&
                                                'line-through'
                                            "
                                        >
                                            {{ entry.name }}
                                        </span>
                                        <span
                                            v-if="entry.recipeTitle"
                                            class="mt-0.5 flex items-center gap-1 text-[11px] text-ink-faint"
                                        >
                                            <UtensilsCrossed class="size-3" />
                                            <span class="line-clamp-1">{{
                                                entry.recipeTitle
                                            }}</span>
                                        </span>
                                        <span
                                            v-else-if="entry.kind === 'extra'"
                                            class="mt-0.5 flex items-center gap-1 text-[11px] text-ink-faint"
                                        >
                                            <Plus class="size-3" /> Extra
                                        </span>
                                    </span>
                                    <span
                                        :class="[
                                            'shrink-0 font-semibold tabular-nums',
                                            isEntryChecked(entry)
                                                ? 'text-ink/65'
                                                : 'text-ink-soft',
                                        ]"
                                    >
                                        {{ entry.amount }}
                                    </span>
                                </button>
                                <button
                                    v-if="entry.kind === 'extra'"
                                    type="button"
                                    aria-label="Extra verwijderen"
                                    class="grid w-10 shrink-0 place-items-center rounded-xl border border-rule text-ink-faint transition hover:border-warn/40 hover:text-warn"
                                    @click="removeExtra(entry)"
                                >
                                    <Trash2 class="size-4" />
                                </button>
                            </div>
                        </li>
                    </ul>
                </section>

                <p
                    v-if="aisleGroups.length === 0"
                    class="rounded-3xl bg-block-pink p-5 text-center text-sm leading-relaxed text-ink"
                >
                    Je hebt alles al in huis — niks meer te halen.
                </p>

                <section
                    v-if="alreadyAtHomeEntries.length > 0"
                    class="rounded-3xl bg-block-sky/40 p-5 md:p-6"
                >
                    <div class="mb-4 flex items-baseline justify-between gap-3">
                        <div class="min-w-0">
                            <p
                                class="text-[11px] font-semibold tracking-[0.2em] text-ink-faint uppercase"
                            >
                                Hoef je niet te halen
                            </p>
                            <h2
                                class="font-display flex items-center gap-2 text-xl leading-tight"
                            >
                                <Home class="size-5" /> Al thuis
                            </h2>
                        </div>
                        <span
                            class="shrink-0 text-[11px] font-semibold tracking-[0.18em] text-ink-faint uppercase"
                        >
                            {{ alreadyAtHomeEntries.length }}
                        </span>
                    </div>

                    <ul class="flex flex-col gap-1.5">
                        <li
                            v-for="entry in alreadyAtHomeEntries"
                            :key="entry.key"
                        >
                            <button
                                type="button"
                                class="flex w-full items-center gap-3 rounded-xl border border-transparent bg-cream/60 px-3 py-2.5 text-left text-sm text-ink/60 transition hover:bg-cream active:scale-[0.99]"
                                @click="toggleEntry(entry)"
                            >
                                <span
                                    class="grid size-6 shrink-0 place-items-center rounded-full border-2 border-ink/40 bg-ink/40 text-cream"
                                >
                                    <Check class="size-3.5" />
                                </span>
                                <span class="flex-1 leading-snug line-through">
                                    {{ entry.name }}
                                </span>
                                <span class="shrink-0 tabular-nums">
                                    {{ entry.amount }}
                                </span>
                            </button>
                        </li>
                    </ul>
                </section>
            </div>

            <div v-else class="mt-5 flex flex-col gap-5">
                <section
                    v-for="block in recipeBlocks"
                    :key="block.recipe.id"
                    class="rounded-3xl bg-cream-soft p-5 md:p-6"
                >
                    <div class="mb-4 flex items-baseline justify-between gap-3">
                        <div class="min-w-0">
                            <p
                                v-if="isShortlist"
                                class="text-[11px] font-semibold tracking-[0.2em] text-ink-faint uppercase"
                            >
                                Gerecht
                            </p>
                            <h2 class="font-display text-xl leading-tight">
                                {{
                                    isShortlist
                                        ? block.recipe.title
                                        : isShopping
                                          ? 'Boodschappenlijst'
                                          : 'Ingrediënten'
                                }}
                            </h2>
                        </div>
                        <span
                            class="shrink-0 text-[11px] font-semibold tracking-[0.18em] text-ink-faint uppercase"
                        >
                            {{ blockCheckedCount(block) }}/{{
                                block.recipe.ingredients.length
                            }}
                        </span>
                    </div>

                    <div class="flex flex-col gap-4">
                        <div
                            v-for="(group, groupIdx) in block.groups"
                            :key="`g-${block.recipe.id}-${groupIdx}`"
                            class="flex flex-col gap-1.5"
                        >
                            <h3
                                v-if="group.section"
                                class="px-1 pt-1 text-[11px] font-semibold tracking-[0.2em] text-ink-faint uppercase"
                            >
                                {{ group.section }}
                            </h3>
                            <ul class="flex flex-col gap-1.5">
                                <li
                                    v-for="ingredient in group.items"
                                    :key="ingredient.id"
                                >
                                    <button
                                        type="button"
                                        :class="[
                                            'flex w-full items-center gap-3 rounded-xl border px-3 py-3 text-left text-sm transition active:scale-[0.99]',
                                            checkedIngredients.get(
                                                ingredient.id,
                                            ) === 'home'
                                                ? 'border-transparent bg-block-sky/70 text-ink/75'
                                                : checkedIngredients.get(
                                                        ingredient.id,
                                                    ) === 'shopping'
                                                  ? 'border-transparent bg-block-lime/80 text-ink/75'
                                                  : 'border-rule bg-cream text-ink hover:bg-block-cream',
                                        ]"
                                        @click="toggleIngredient(ingredient)"
                                    >
                                        <span
                                            :class="[
                                                'grid size-7 shrink-0 place-items-center rounded-full border-2 transition',
                                                checkedIngredients.has(
                                                    ingredient.id,
                                                )
                                                    ? 'border-ink bg-ink text-cream'
                                                    : 'border-ink/30 bg-cream',
                                            ]"
                                        >
                                            <Check
                                                v-if="
                                                    checkedIngredients.has(
                                                        ingredient.id,
                                                    )
                                                "
                                                class="size-4"
                                            />
                                        </span>
                                        <span
                                            :class="[
                                                'flex-1 leading-snug',
                                                checkedIngredients.has(
                                                    ingredient.id,
                                                ) && 'line-through',
                                            ]"
                                        >
                                            {{ ingredient.name }}
                                        </span>
                                        <Home
                                            v-if="
                                                checkedIngredients.get(
                                                    ingredient.id,
                                                ) === 'home'
                                            "
                                            class="size-3.5 shrink-0 text-ink/55"
                                        />
                                        <ShoppingBasket
                                            v-else-if="
                                                checkedIngredients.get(
                                                    ingredient.id,
                                                ) === 'shopping'
                                            "
                                            class="size-3.5 shrink-0 text-ink/55"
                                        />
                                        <span
                                            :class="[
                                                'shrink-0 font-semibold tabular-nums',
                                                checkedIngredients.has(
                                                    ingredient.id,
                                                )
                                                    ? 'text-ink/65'
                                                    : 'text-ink-soft',
                                            ]"
                                        >
                                            {{ ingredientAmount(ingredient) }}
                                        </span>
                                    </button>
                                </li>
                            </ul>
                        </div>
                    </div>
                </section>

                <section
                    v-if="extraEntries.length > 0"
                    class="rounded-3xl bg-block-cream p-5 md:p-6"
                >
                    <div class="mb-4 flex items-baseline justify-between gap-3">
                        <div class="min-w-0">
                            <p
                                class="text-[11px] font-semibold tracking-[0.2em] text-ink-faint uppercase"
                            >
                                Losse dingen
                            </p>
                            <h2 class="font-display text-xl leading-tight">
                                Extra's
                            </h2>
                        </div>
                        <span
                            class="shrink-0 text-[11px] font-semibold tracking-[0.18em] text-ink-faint uppercase"
                        >
                            {{ checkedInGroup(extraEntries) }}/{{
                                extraEntries.length
                            }}
                        </span>
                    </div>

                    <ul class="flex flex-col gap-1.5">
                        <li v-for="entry in extraEntries" :key="entry.key">
                            <div class="flex items-stretch gap-1.5">
                                <button
                                    type="button"
                                    :class="[
                                        'flex flex-1 items-center gap-3 rounded-xl border px-3 py-3 text-left text-sm transition active:scale-[0.99]',
                                        entryPhase(entry) === 'home'
                                            ? 'border-transparent bg-block-sky/70 text-ink/75'
                                            : entryPhase(entry) === 'shopping'
                                              ? 'border-transparent bg-block-lime/80 text-ink/75'
                                              : 'border-rule bg-cream text-ink hover:bg-block-cream',
                                    ]"
                                    @click="toggleEntry(entry)"
                                >
                                    <span
                                        :class="[
                                            'grid size-7 shrink-0 place-items-center rounded-full border-2 transition',
                                            isEntryChecked(entry)
                                                ? 'border-ink bg-ink text-cream'
                                                : 'border-ink/30 bg-cream',
                                        ]"
                                    >
                                        <Check
                                            v-if="isEntryChecked(entry)"
                                            class="size-4"
                                        />
                                    </span>
                                    <span
                                        :class="[
                                            'flex-1 leading-snug',
                                            isEntryChecked(entry) &&
                                                'line-through',
                                        ]"
                                    >
                                        {{ entry.name }}
                                    </span>
                                    <span
                                        :class="[
                                            'shrink-0 font-semibold tabular-nums',
                                            isEntryChecked(entry)
                                                ? 'text-ink/65'
                                                : 'text-ink-soft',
                                        ]"
                                    >
                                        {{ entry.amount }}
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    aria-label="Extra verwijderen"
                                    class="grid w-10 shrink-0 place-items-center rounded-xl border border-rule text-ink-faint transition hover:border-warn/40 hover:text-warn"
                                    @click="removeExtra(entry)"
                                >
                                    <Trash2 class="size-4" />
                                </button>
                            </div>
                        </li>
                    </ul>
                </section>
            </div>

            <section class="mt-5 rounded-3xl bg-cream-soft p-5 md:p-6">
                <h2 class="font-display text-xl leading-tight">
                    Nog iets meenemen?
                </h2>
                <p class="mt-1 text-sm leading-relaxed text-ink-soft">
                    Zin in een toetje, of toch nog wc-papier nodig? Zet het
                    erbij — het geldt alleen voor deze ronde.
                </p>

                <form
                    class="mt-4 flex flex-col gap-2 sm:flex-row"
                    @submit.prevent="addExtra"
                >
                    <input
                        v-model="extrasForm.name"
                        type="text"
                        maxlength="120"
                        placeholder="Bijv. tiramisu"
                        class="flex-1 rounded-xl border border-rule bg-cream px-3 py-3 text-sm text-ink placeholder:text-ink-faint focus:border-ink/40 focus:outline-none"
                    />
                    <input
                        v-model="extrasForm.quantity_text"
                        type="text"
                        maxlength="40"
                        placeholder="1 bakje"
                        class="rounded-xl border border-rule bg-cream px-3 py-3 text-sm text-ink placeholder:text-ink-faint focus:border-ink/40 focus:outline-none sm:w-32"
                    />
                    <button
                        type="submit"
                        :disabled="
                            extrasForm.processing ||
                            extrasForm.name.trim() === ''
                        "
                        class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-ink px-4 py-3 text-sm font-semibold text-cream transition hover:bg-[#3A2C24] active:scale-[0.98] disabled:opacity-40"
                    >
                        <LoaderCircle
                            v-if="extrasForm.processing"
                            class="size-4 animate-spin"
                        />
                        <Plus v-else class="size-4" />
                        Toevoegen
                    </button>
                </form>
                <p v-if="extrasForm.errors.name" class="mt-2 text-xs text-warn">
                    {{ extrasForm.errors.name }}
                </p>
                <p
                    v-else-if="extrasForm.errors.quantity_text"
                    class="mt-2 text-xs text-warn"
                >
                    {{ extrasForm.errors.quantity_text }}
                </p>
            </section>

            <p
                v-if="
                    !isShopping && checkedCount === totalCount && totalCount > 0
                "
                class="mt-4 rounded-2xl bg-block-pink p-4 text-center text-sm leading-relaxed text-ink"
            >
                Alles thuis? Mooi — je hoeft niks te halen. Je kan meteen door
                naar koken.
            </p>
        </main>

        <div
            class="fixed inset-x-0 bottom-0 z-40 border-t border-rule/40 bg-cream/95 backdrop-blur"
        >
            <div class="mx-auto flex max-w-2xl items-center gap-2 px-4 py-3">
                <template v-if="!isShopping">
                    <button
                        type="button"
                        class="inline-flex flex-1 items-center justify-center gap-2 rounded-full bg-ink px-5 py-3 text-sm font-semibold text-cream transition hover:bg-[#3A2C24] active:scale-[0.98]"
                        @click="advanceToShopping"
                    >
                        <Bike class="size-4" />
                        <span v-if="remainingCount === 0"
                            >Alles thuis — door naar winkel</span
                        >
                        <span v-else>
                            Op naar de winkel
                            <span
                                class="ml-1 font-mono tabular-nums opacity-80"
                            >
                                ({{ remainingCount }} te halen)
                            </span>
                        </span>
                        <ArrowRight class="size-4" />
                    </button>
                </template>
                <template v-else>
                    <button
                        type="button"
                        class="inline-flex items-center justify-center gap-2 rounded-full border border-rule bg-cream-soft px-4 py-3 text-sm font-medium text-ink-soft transition hover:bg-block-cream"
                        @click="backToHome"
                    >
                        <ArrowLeft class="size-4" /> Terug
                    </button>
                    <button
                        type="button"
                        :disabled="totalCount > 0 && checkedCount < totalCount"
                        :class="[
                            'inline-flex flex-1 items-center justify-center gap-2 rounded-full px-5 py-3 text-sm font-semibold transition active:scale-[0.98]',
                            totalCount === 0 || checkedCount === totalCount
                                ? 'bg-brand text-ink hover:bg-[#d35a31]'
                                : 'bg-ink/10 text-ink/40',
                        ]"
                        @click="complete"
                    >
                        <ChefHat class="size-4" /> Klaar om te koken!
                    </button>
                </template>
            </div>
        </div>
    </div>
</template>
