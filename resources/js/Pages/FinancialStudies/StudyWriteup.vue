<template>
  <!-- ── Trigger Button ─────────────────────────────────────────────────────── -->
  <button type="button" class="btn btn-line sm" :class="{ 'has-text': hasText }" @click="open = true">
    <ZvIcon name="report" :size="15" />
    {{ tx('Write-up') }}
    <span v-if="hasText" class="writeup-dot" :aria-label="tx('has text')"></span>
  </button>

  <!-- ── Drawer ─────────────────────────────────────────────────────────────── -->
  <ZvDrawer :open="open" :title="tx('{stepLabel} — Write-up', { stepLabel: stepLabel })" :subtitle="studyName" :eyebrow="stepIcon" @close="open = false">
    <template #actions>
      <!-- EN / AR toggle -->
      <div class="seg" role="group" :aria-label="tx('Write-up language')">
        <button type="button" class="btn sm" :class="{ 'btn-line': lang !== 'en' }" :aria-pressed="lang === 'en'" @click="lang = 'en'">{{ tx('EN') }}</button>
        <button type="button" class="btn sm" :class="{ 'btn-line': lang !== 'ar' }" :aria-pressed="lang === 'ar'" @click="lang = 'ar'">{{ tx('AR') }}</button>
      </div>
    </template>

    <!-- ── AUTO SUMMARY TABLE ────────────────────────────────────────── -->
    <template v-if="summaryRows && summaryRows.length">
      <p class="eyebrow">{{ tx('📊 Auto Summary — {stepLabel}', { stepLabel: stepLabel }) }}</p>
      <div class="tw nomax mb3">
        <table class="summary-table">
          <thead>
            <tr>
              <th v-for="col in summaryColumns" :key="col.key">{{ tx(col.label) }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, i) in summaryRows" :key="i" :class="{ sub: row._section, tot: row._total }">
              <!-- Section header row -->
              <td v-if="row._section" :colspan="summaryColumns.length">{{ row.item }}</td>
              <!-- Normal data row -->
              <template v-else>
                <td v-for="(col, ci) in summaryColumns" :key="col.key" :class="ci === 0 ? 'item-cell' : 'value-cell'">
                  {{ row[col.key] ?? '—' }}
                </td>
              </template>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- ── PILLS (optional tags) ─────────────────────────────────────── -->
    <div v-if="summaryPills && summaryPills.length" class="pills mb3">
      <span v-for="pill in summaryPills" :key="pill.label" class="badge pill" :class="`pill-${pill.tone || 'k1'}`">
        {{ tx(pill.label) }}
      </span>
    </div>

    <!-- ── YOUR ANALYSIS ─────────────────────────────────────────────── -->
    <p class="eyebrow">{{ tx('✍️ Your Analysis') }}</p>
    <textarea
      v-model="localText"
      :dir="lang === 'ar' ? 'rtl' : 'ltr'"
      :placeholder="lang === 'ar'
        ? `اكتب تحليلك لقسم ${stepLabel} هنا…\n\nتلميح: اذكر الملاحظات الرئيسية والمخاطر والافتراضات والتوصيات.`
        : tx('Write your analysis for the {stepLabel} section here… Tip: Mention key observations, risks, assumptions, and recommendations.', { stepLabel: stepLabel })"
      rows="10"
      class="pin writeup-text"
    />

    <template #footer>
      <span class="small dim">{{ tx('Auto-saved as you type') }}</span>
      <button type="button" class="btn" @click="done">{{ tx('Done') }}</button>
    </template>
  </ZvDrawer>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import ZvDrawer from '@/Components/Zavero/ZvDrawer.vue'
import ZvIcon from '@/Components/Zavero/ZvIcon.vue'
import { tx } from '@/i18n/tx'

const props = defineProps({
  studyName:      { type: String, default: '' },
  stepKey:        { type: String, required: true },
  stepLabel:      { type: String, required: true },
  stepIcon:       { type: String, default: '📋' },

  // Saved state from parent
  savedText:      { type: String,  default: '' },
  savedLang:      { type: String,  default: 'en' },

  // Smart summary — parent passes these in
  summaryColumns: { type: Array, default: () => [] },
  // e.g. [{ key: 'item', label: 'Item' }, { key: 'value', label: 'Value' }]

  summaryRows:    { type: Array, default: () => [] },
  // e.g. [{ item: '— Reserve', _section: true }, { item: 'Legal Reserve', value: '10%' }, { item: 'TOTAL', value: '—', _total: true }]

  summaryPills:   { type: Array, default: () => [] },
  // e.g. [{ label: 'Leasing', tone: 'k1' }] — tone: a ZAVERO chart colour k1 … k6 (blue, amber, green, violet, pink, cyan) or red
})

const emit = defineEmits(['update:savedText', 'update:savedLang'])

const open      = ref(false)
const localText = ref(props.savedText)
const lang      = ref(props.savedLang)
const hasText   = computed(() => localText.value.trim().length > 0)

// Sync from parent if it changes externally
watch(() => props.savedText, v => { localText.value = v })
watch(() => props.savedLang, v => { lang.value = v })

// Auto-emit on every change so parent always has latest
watch(localText, v => emit('update:savedText', v))
watch(lang,     v => emit('update:savedLang', v))

function done() {
  open.value = false
}
</script>

<style scoped>
.btn.has-text {
  border-color: var(--sec);
  color: var(--sec-ink);
}

.writeup-dot {
  display: inline-block;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--green);
}

.summary-table {
  min-width: 100%;
}

.summary-table .item-cell {
  max-width: 340px;
  white-space: normal;
  color: var(--mute);
  padding-inline-start: 20px;
}

.summary-table tr.tot .item-cell {
  color: var(--ink);
}

.summary-table .value-cell {
  white-space: normal;
}

.pills {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.pill {
  --tone: var(--k1);
  background: color-mix(in srgb, var(--tone) 15%, var(--card));
  color: color-mix(in srgb, var(--tone) 72%, var(--ink));
}

.pill-k2 { --tone: var(--k2); }
.pill-k3 { --tone: var(--k3); }
.pill-k4 { --tone: var(--k4); }
.pill-k5 { --tone: var(--k5); }
.pill-k6 { --tone: var(--k6); }
.pill-red { --tone: var(--red); }

.writeup-text {
  width: 100%;
  min-height: 220px;
  text-align: start;
  line-height: 1.7;
  resize: vertical;
}
</style>
