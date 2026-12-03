<template>
  <Head :title="tx('P&L Mapping — {name}', { name: company.name })" />
  <ZaveroLayout accent="blue">

    <div class="pagehead">
      <div>
        <Link :href="`/companies/${company.id}`" class="backlink">{{ tx('← Back to {name}', { name: company.name }) }}</Link>
        <h2 class="mt2">{{ tx('P&L Category Mapping') }}</h2>
        <p class="lead mb0">{{ tx('{name} — Assign each expense category to its P&L line. Done once, reused everywhere.', { name: company.name }) }}</p>
      </div>
      <div class="actions">
        <Link :href="`/companies/${company.id}/profitability`" class="btn btn-line">{{ tx('← Back to Dashboard') }}</Link>
        <button type="button" class="btn" :disabled="saving" @click="saveAll">
          {{ saving ? tx('Saving...') : tx('Save Mappings') }}
        </button>
      </div>
    </div>

    <div v-if="saved" class="note ok">{{ tx('✓ Mappings saved successfully!') }}</div>

    <!-- the P&L lines and how they add up -->
    <section class="card">
      <p class="eyebrow">{{ tx('How the P&L waterfall is built') }}</p>
      <div class="pl-keys">
        <div v-for="(label, key) in plLines" :key="key" class="pl-key" :class="lineColor(key)">
          <span class="pl-dot" aria-hidden="true"></span>
          <div>
            <strong>{{ lineShort(key) }}</strong>
            <p class="mute small mb0">{{ label }}</p>
          </div>
        </div>
      </div>
      <p class="mute small mt3 mb0">
        <strong class="pl-ink">{{ tx('Formula:') }}</strong>
        {{ tx('Revenue − COGS =') }} <b class="pl-term tone-green">{{ tx('Gross Profit') }}</b> {{ tx('→ − OpEx − Other =') }} <b class="pl-term tone-blue">{{ tx('EBITDA') }}</b> {{ tx('→ − D&A =') }} <b class="pl-term tone-violet">{{ tx('EBIT') }}</b> {{ tx('→ − Interest =') }} <b class="pl-term tone-amber">{{ tx('EBT') }}</b> {{ tx('→ − Tax =') }} <b class="pl-term tone-green">{{ tx('Net Profit') }}</b>
      </p>
    </section>

    <!-- every category on one line -->
    <div class="row pl-bulk">
      <span class="eyebrow mb0">{{ tx('Bulk assign:') }}</span>
      <button v-for="(label, key) in plLines" :key="key" type="button" class="pl-pill" :class="lineColor(key)" @click="assignAll(key)">
        {{ tx('All → {lineShort}', { lineShort: lineShort(key) }) }}
      </button>
    </div>

    <!-- the categories -->
    <section class="card">
      <div class="row pl-head">
        <p class="eyebrow mb0">{{ tx('{n} Expense Categories', { n: categories.length }) }}</p>
        <p class="mute small mb0 pl-count">{{ tx('{unmappedCount} unmapped', { unmappedCount: unmappedCount }) }}</p>
      </div>

      <div v-for="cat in categories" :key="cat" class="pl-row">
        <div class="pl-name">
          <span class="pl-dot" :class="localMappings[cat] ? lineColor(localMappings[cat]) : ''" aria-hidden="true"></span>
          <strong>{{ cat }}</strong>
        </div>
        <div class="pl-pills" role="group" :aria-label="tx('P&L line of {cat}', { cat: cat })">
          <button v-for="(label, key) in plLines" :key="key" type="button" class="pl-pill" :class="[lineColor(key), { on: localMappings[cat] === key }]"
            :aria-pressed="String(localMappings[cat] === key)" @click="localMappings[cat] = key">
            {{ lineShort(key) }}
          </button>
        </div>
      </div>
    </section>

    <div class="toolbar pl-bar">
      <button type="button" class="btn" :disabled="saving" @click="saveAll">
        {{ saving ? tx('Saving...') : tx('Save All Mappings') }}
      </button>
    </div>

  </ZaveroLayout>
</template>

<script setup>
import { ref, computed, reactive } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import axios from 'axios'
import { tx } from '@/i18n/tx'

const props = defineProps({
  company:    Object,
  categories: Array,
  mappings:   Object,
  plLines:    Object,
})

const saving = ref(false)
const saved  = ref(false)

// Local copy of mappings — reactive object keyed by category
const localMappings = reactive({ ...props.mappings })

const unmappedCount = computed(() =>
  props.categories.filter(c => !localMappings[c]).length
)

// the ZAVERO tone of each P&L line; "other" and an unknown line stay grey (no tone)
const LINE_COLORS = {
  cogs:     'tone-red',
  opex:     'tone-amber',
  da:       'tone-violet',
  interest: 'tone-blue',
  tax:      'tone-cyan',
  other:    '',
}

const LINE_SHORT = {
  cogs:     'COGS',
  opex:     'OpEx',
  da:       'D&A',
  interest: 'Interest',
  tax:      'Tax',
  other:    'Other',
}

function lineColor(key) { return LINE_COLORS[key] ?? '' }
function lineShort(key) { return LINE_SHORT[key]  ?? key }

function assignAll(plLine) {
  props.categories.forEach(cat => { localMappings[cat] = plLine })
}

async function saveAll() {
  saving.value = true
  saved.value  = false
  try {
    await axios.post(`/companies/${props.company.id}/profitability/mapping`, {
      mappings: { ...localMappings }
    })
    saved.value = true
    setTimeout(() => { saved.value = false }, 3000)
  } catch (e) {
    console.error(e)
  } finally {
    saving.value = false
  }
}
</script>

<style scoped>
.pl-keys {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
  gap: var(--s2);
}

.pl-key {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 8px 12px;
  border: 1px solid var(--line);
  border-radius: var(--r-sm);
  background: var(--surface-2);
}

/* a line's colour comes from the tone class on it or on its box; no tone = grey */
.pl-dot {
  flex: 0 0 11px;
  width: 11px;
  height: 11px;
  border-radius: 50%;
  background: var(--tone, var(--faint));
}

.pl-ink {
  color: var(--ink);
}

.pl-term {
  color: color-mix(in srgb, var(--tone) 72%, var(--ink));
}

.pl-bulk {
  margin-bottom: var(--s4);
}

.pl-head {
  justify-content: space-between;
  padding-bottom: var(--s2);
}

.pl-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--s2) var(--s4);
  padding: 12px 0;
  border-top: 1px solid var(--line);
}

.pl-name {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}

.pl-pills {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 6px;
}

.pl-pill {
  height: 28px;
  padding: 0 12px;
  border: 1.5px solid var(--line-2);
  border-radius: 999px;
  background: transparent;
  color: var(--mute);
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
}

.pl-pill:hover {
  border-color: var(--tone, var(--faint));
  color: var(--ink);
}

.pl-pill.on,
.pl-bulk .pl-pill {
  border-color: color-mix(in srgb, var(--tone, var(--faint)) 55%, var(--line));
  background: color-mix(in srgb, var(--tone, var(--faint)) 16%, var(--card));
  color: color-mix(in srgb, var(--tone, var(--faint)) 72%, var(--ink));
}

.pl-pill.on {
  border-color: var(--tone, var(--faint));
}

.pl-bar {
  justify-content: flex-end;
  border-bottom: 0;
}
</style>
