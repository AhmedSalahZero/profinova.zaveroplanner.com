<template>
  <!-- ── Trigger Button ─────────────────────────────────────────────────────── -->
  <button @click="open = true"
    class="flex items-center gap-2 text-sm font-medium px-4 py-2 rounded-lg transition-colors"
    :style="hasText
      ? 'background:#1d4ed8; border:1px solid #3b82f6; color:#fff;'
      : 'background:var(--blue-soft); border:1px solid var(--line); color:var(--mute);'">
    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
        d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5
           m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
    </svg>
    Write-up
    <span v-if="hasText" class="w-2 h-2 rounded-full bg-cyan-400 inline-block"></span>
  </button>

  <!-- ── Backdrop ───────────────────────────────────────────────────────────── -->
  <Teleport to="body">
    <Transition name="backdrop-fade">
      <div v-if="open"
        class="fixed inset-0 z-40"
        style="background:rgba(0,0,0,0.55);"
        @click="open = false" />
    </Transition>

    <!-- ── Slide Panel ───────────────────────────────────────────────────────── -->
    <Transition name="panel-slide">
      <div v-if="open"
        class="fixed top-0 right-0 h-full z-50 flex flex-col"
        style="width:540px; background:var(--surface-2); border-left:1px solid var(--line); box-shadow:-8px 0 32px rgba(0,0,0,0.5);">

        <!-- Header -->
        <div class="flex items-start justify-between px-6 py-5"
          style="border-bottom:1px solid var(--line); flex-shrink:0;">
          <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-lg flex items-center justify-center text-lg flex-shrink-0"
              style="background:rgba(59,130,246,0.15); border:1px solid rgba(59,130,246,0.3);">
              {{ stepIcon }}
            </div>
            <div>
              <div class="text-xs font-semibold uppercase tracking-widest mb-0.5"
                style="color:var(--blue-ink);">{{ stepLabel }} — Write-up</div>
              <div class="text-sm font-medium" style="color:var(--mute);">{{ studyName }}</div>
            </div>
          </div>
          <div class="flex items-center gap-2">
            <!-- EN / AR toggle -->
            <div class="flex rounded-lg overflow-hidden" style="border:1px solid var(--line);">
              <button @click="lang = 'en'"
                class="px-3 py-1.5 text-xs font-bold transition-colors"
                :style="lang === 'en'
                  ? 'background:#1d4ed8; color:#fff;'
                  : 'background:transparent; color:var(--mute);'">EN</button>
              <button @click="lang = 'ar'"
                class="px-3 py-1.5 text-xs font-bold transition-colors"
                :style="lang === 'ar'
                  ? 'background:#1d4ed8; color:#fff;'
                  : 'background:transparent; color:var(--mute);'">AR</button>
            </div>
            <button @click="open = false"
              class="w-8 h-8 rounded-lg flex items-center justify-center transition-colors"
              style="color:var(--mute); background:transparent;"
              @mouseenter="$event.target.style.background='var(--blue-soft)'; $event.target.style.color='var(--ink)'"
              @mouseleave="$event.target.style.background='transparent'; $event.target.style.color='var(--mute)'">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>
        </div>

        <!-- Scrollable body -->
        <div class="flex-1 overflow-y-auto px-6 py-5 space-y-5">

          <!-- ── AUTO SUMMARY TABLE ────────────────────────────────────────── -->
          <div v-if="summaryRows && summaryRows.length">
            <div class="flex items-center gap-2 mb-3">
              <span class="text-xs font-bold uppercase tracking-widest" style="color:color-mix(in srgb, var(--cyan) 72%, var(--ink));">
                📊 Auto Summary — {{ stepLabel }}
              </span>
            </div>
            <div class="rounded-xl overflow-hidden" style="border:1px solid var(--line);">
              <table class="w-full text-sm">
                <thead>
                  <tr style="background:var(--surface-2); border-bottom:1px solid var(--line);">
                    <th v-for="col in summaryColumns" :key="col.key"
                      class="px-4 py-2.5 text-left text-xs font-bold uppercase tracking-wider"
                      :style="`color:${col.color || 'var(--mute)'};`">
                      {{ col.label }}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, i) in summaryRows" :key="i"
                    :style="row._section
                      ? 'background:var(--card); border-top:1px solid var(--line);'
                      : row._total
                        ? 'background:var(--surface-2); border-top:1px solid var(--line);'
                        : i % 2 === 0 ? 'background:var(--surface-2);' : 'background:var(--surface-2);'">
                    <!-- Section header row -->
                    <td v-if="row._section" :colspan="summaryColumns.length"
                      class="px-4 py-2 text-xs font-bold uppercase tracking-widest"
                      style="color:color-mix(in srgb, var(--cyan) 72%, var(--ink)); letter-spacing:0.1em;">
                      {{ row.item }}
                    </td>
                    <!-- Normal data row -->
                    <template v-else>
                      <td v-for="col in summaryColumns" :key="col.key"
                        class="px-4 py-2 text-xs"
                        :style="col.key === summaryColumns[0].key
                          ? row._total ? 'color:var(--ink); font-weight:700; padding-left:20px;' : 'color:var(--mute); padding-left:20px;'
                          : `color:${row._total ? 'color-mix(in srgb, var(--cyan) 72%, var(--ink))' : 'var(--ink)'}; font-weight:${row._total ? '700' : '400'};`">
                        {{ row[col.key] ?? '—' }}
                      </td>
                    </template>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- ── PILLS (optional tags) ─────────────────────────────────────── -->
          <div v-if="summaryPills && summaryPills.length" class="flex flex-wrap gap-2">
            <span v-for="pill in summaryPills" :key="pill.label"
              class="text-xs px-3 py-1 rounded-full font-medium"
              :style="`background:${pill.bg || 'rgba(59,130,246,0.15)'}; color:${pill.color || 'var(--blue-ink)'}; border:1px solid ${pill.border || 'rgba(59,130,246,0.3)'};`">
              {{ pill.label }}
            </span>
          </div>

          <!-- ── YOUR ANALYSIS ─────────────────────────────────────────────── -->
          <div>
            <div class="flex items-center gap-2 mb-3">
              <span class="text-xs font-bold uppercase tracking-widest" style="color:var(--amber-ink);">
                ✍️ Your Analysis
              </span>
            </div>
            <textarea
              v-model="localText"
              :dir="lang === 'ar' ? 'rtl' : 'ltr'"
              :placeholder="lang === 'ar'
                ? `اكتب تحليلك لقسم ${stepLabel} هنا…\n\nتلميح: اذكر الملاحظات الرئيسية والمخاطر والافتراضات والتوصيات.`
                : `Write your analysis for the ${stepLabel} section here…\n\nTip: Mention key observations, risks, assumptions, and recommendations.`"
              rows="10"
              class="w-full rounded-xl text-sm resize-none transition-colors"
              style="background:var(--surface-2); border:1px solid var(--line); color:var(--ink);
                     padding:14px 16px; outline:none; line-height:1.7;"
              @focus="$event.target.style.borderColor='#3b82f6'"
              @blur="$event.target.style.borderColor='var(--line)'"
            />
          </div>
        </div>

        <!-- Footer -->
        <div class="flex items-center justify-between px-6 py-4"
          style="border-top:1px solid var(--line); flex-shrink:0; background:var(--surface-2);">
          <span class="text-xs" style="color:var(--faint);">Auto-saved as you type</span>
          <button @click="done"
            class="text-sm font-semibold px-6 py-2 rounded-lg transition-colors"
            style="background:#1d4ed8; color:#fff; border:1px solid #3b82f6;">
            Done
          </button>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<script setup>
import { ref, computed, watch } from 'vue'

const props = defineProps({
  studyName:      { type: String, default: '' },
  stepKey:        { type: String, required: true },
  stepLabel:      { type: String, required: true },
  stepIcon:       { type: String, default: '📋' },
  accentColor:    { type: String, default: '#3b82f6' },

  // Saved state from parent
  savedText:      { type: String,  default: '' },
  savedLang:      { type: String,  default: 'en' },

  // Smart summary — parent passes these in
  summaryColumns: { type: Array, default: () => [] },
  // e.g. [{ key: 'label', label: 'Item' }, { key: 'value', label: 'Value', color: '#22d3ee' }]

  summaryRows:    { type: Array, default: () => [] },
  // e.g. [{ label: 'Legal Reserve', value: '10%' }, { label: 'TOTAL', value: '—', _total: true }]

  summaryPills:   { type: Array, default: () => [] },
  // e.g. [{ label: 'Leasing', bg:'rgba(59,130,246,0.15)', color:'#3b82f6', border:'rgba(59,130,246,0.3)' }]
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
/* Backdrop fade */
.backdrop-fade-enter-active,
.backdrop-fade-leave-active { transition: opacity 0.25s ease; }
.backdrop-fade-enter-from,
.backdrop-fade-leave-to    { opacity: 0; }

/* Panel slide from right */
.panel-slide-enter-active,
.panel-slide-leave-active { transition: transform 0.28s cubic-bezier(0.4, 0, 0.2, 1); }
.panel-slide-enter-from,
.panel-slide-leave-to    { transform: translateX(100%); }

textarea::placeholder { color: var(--faint); }
</style>