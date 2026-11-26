<template>
  <Head :title="`Valuation — ${study.name}`" />
  <ZaveroLayout legacy>

    <div class="min-h-screen" style="background:var(--bg);color:var(--ink);">

      <!-- ── HEADER ── -->
      <div style="background:var(--bg);border-bottom:1px solid var(--line);">
        <div class="max-w-full mx-auto px-6 py-5">
          <a :href="`/companies/${company.id}/financial-studies/${study.id}/results`"
            style="display:inline-flex;align-items:center;gap:6px;font-size:13px;color:var(--mute);text-decoration:none;margin-bottom:12px;"
            onmouseover="this.style.color='var(--ink)'" onmouseout="this.style.color='var(--mute)'">
            ← Back to Financial Results
          </a>
          <div>
            <h1 style="font-size:22px;font-weight:700;color:var(--ink);">💎 Company Valuation</h1>
            <p style="color:var(--mute);font-size:13px;margin-top:4px;">
              {{ company.name }} · {{ study.name }} · {{ study.duration_years }}-Year Study · {{ study.study_currency }}
            </p>
          </div>
        </div>
      </div>

      <div class="max-w-full px-6 py-6">

        <!-- ── BLENDED VALUATION HERO ── -->
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr 1fr 1.4fr;gap:12px;margin-bottom:28px;">

          <!-- Method value cards -->
          <div v-for="m in methods" :key="m.key"
            style="background:var(--card);border:1px solid var(--line);border-radius:12px;padding:20px;position:relative;overflow:hidden;">
            <div style="position:absolute;top:0;left:0;right:0;height:3px;"
              :style="`background:${m.color};`"></div>
            <p style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;margin-bottom:8px;"
              :style="`color:${m.color};`">{{ m.label }}</p>
            <p style="font-size:22px;font-weight:700;font-family:monospace;color:var(--ink);margin-bottom:8px;">
              {{ fmtVal(m.value) }}
            </p>
            <div style="display:flex;align-items:center;justify-content:space-between;">
              <span style="font-size:11px;color:var(--faint);">Weight</span>
              <span style="font-size:13px;font-weight:700;"
                :style="`color:${m.color};`">{{ m.weight.toFixed(1) }}%</span>
            </div>
            <!-- Weight bar -->
            <div style="height:3px;background:var(--blue-soft);border-radius:2px;margin-top:8px;overflow:hidden;">
              <div :style="`width:${m.weight}%;height:100%;background:${m.color};border-radius:2px;`"></div>
            </div>
          </div>

          <!-- Blended value hero card -->
          <div style="background:var(--card);border:1px solid #6366f1;border-radius:12px;padding:20px;display:flex;flex-direction:column;justify-content:space-between;">
            <div>
              <p style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--k4);margin-bottom:8px;">
                Blended Valuation
              </p>
              <p style="font-size:30px;font-weight:700;font-family:monospace;color:var(--k4);line-height:1.1;">
                {{ fmtVal(blendedValue) }}
              </p>
              <p style="font-size:11px;color:var(--faint);margin-top:6px;">{{ study.study_currency }}</p>
            </div>
            <!-- Weighted breakdown bar -->
            <div>
              <p style="font-size:10px;color:var(--faint);margin-bottom:6px;">Weight distribution</p>
              <div style="display:flex;height:8px;border-radius:4px;overflow:hidden;gap:1px;">
                <div v-for="m in methods" :key="m.key"
                  :style="`flex:${m.weight};background:${m.color};min-width:${m.weight > 0 ? 2 : 0}px;`">
                </div>
              </div>
              <div style="display:flex;justify-content:space-between;margin-top:6px;">
                <div v-for="m in methods" :key="m.key" style="display:flex;align-items:center;gap:3px;">
                  <div :style="`width:6px;height:6px;border-radius:50%;background:${m.color};`"></div>
                  <span style="font-size:10px;color:var(--faint);">{{ m.key.toUpperCase() }}</span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- ── ASSUMPTIONS STRIP ── -->
        <div style="background:var(--card);border:1px solid var(--line);border-radius:12px;padding:16px 20px;margin-bottom:28px;display:flex;align-items:center;gap:32px;flex-wrap:wrap;">
          <p style="font-size:11px;font-weight:700;color:var(--faint);text-transform:uppercase;letter-spacing:.06em;margin-right:8px;">Assumptions</p>
          <div v-for="a in assumptionPills" :key="a.label" style="display:flex;flex-direction:column;gap:2px;">
            <span style="font-size:10px;color:var(--faint);text-transform:uppercase;letter-spacing:.05em;">{{ a.label }}</span>
            <span style="font-size:14px;font-weight:700;font-family:monospace;color:var(--ink);">{{ a.value }}</span>
          </div>
        </div>

        <!-- ── TWO COLUMN LAYOUT: DCF Schedule + Method Breakdown ── -->
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:28px;">

          <!-- DCF Schedule Table -->
          <div style="background:var(--card);border:1px solid var(--line);border-radius:12px;overflow:hidden;">
            <div style="padding:14px 20px;border-bottom:1px solid var(--line);">
              <p style="font-size:13px;font-weight:700;color:var(--ink);margin:0;">DCF Schedule</p>
              <p style="font-size:11px;color:var(--mute);margin-top:2px;">
                Free Cash Flow = Net Profit + Depreciation &amp; Amortisation − CAPEX · Discount rate {{ assumptions.cost_of_equity_pct.toFixed(1) }}%
              </p>
            </div>
            <table style="width:100%;border-collapse:collapse;">
              <thead>
                <tr style="background:var(--blue-soft);">
                  <th style="text-align:left;font-size:11px;color:var(--mute);padding:8px 16px;text-transform:uppercase;letter-spacing:.05em;">Year</th>
                  <th style="text-align:right;font-size:11px;color:var(--mute);padding:8px 16px;text-transform:uppercase;letter-spacing:.05em;">FCF</th>
                  <th style="text-align:right;font-size:11px;color:var(--mute);padding:8px 16px;text-transform:uppercase;letter-spacing:.05em;">Disc. Factor</th>
                  <th style="text-align:right;font-size:11px;color:var(--mute);padding:8px 16px;text-transform:uppercase;letter-spacing:.05em;">PV of FCF</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in dcfData.rows" :key="row.year"
                  style="border-bottom:1px solid var(--line);">
                  <td style="padding:9px 16px;font-size:13px;color:var(--mute);">FY {{ row.year }}</td>
                  <td style="text-align:right;padding:9px 16px;font-family:monospace;font-size:13px;"
                    :style="`color:${row.fcf >= 0 ? 'var(--green-ink)' : 'var(--red-ink)'};`">
                    {{ fmtCell(row.fcf) }}
                  </td>
                  <td style="text-align:right;padding:9px 16px;font-family:monospace;font-size:13px;color:var(--mute);">
                    {{ row.df.toFixed(4) }}
                  </td>
                  <td style="text-align:right;padding:9px 16px;font-family:monospace;font-size:13px;"
                    :style="`color:${row.pv >= 0 ? 'var(--blue-ink)' : 'var(--red-ink)'};`">
                    {{ fmtCell(row.pv) }}
                  </td>
                </tr>
                <!-- Terminal value row -->
                <tr style="border-bottom:1px solid var(--line);background:var(--surface-2);">
                  <td style="padding:9px 16px;font-size:13px;color:var(--k4);font-weight:600;">Terminal Value</td>
                  <td style="text-align:right;padding:9px 16px;font-family:monospace;font-size:13px;color:var(--faint);">
                    {{ fmtCell(dcfData.terminal_value) }}
                  </td>
                  <td style="text-align:right;padding:9px 16px;font-family:monospace;font-size:13px;color:var(--faint);">
                    Gordon Growth
                  </td>
                  <td style="text-align:right;padding:9px 16px;font-family:monospace;font-size:13px;color:var(--k4);font-weight:600;">
                    {{ fmtCell(dcfData.terminal_pv) }}
                  </td>
                </tr>
                <!-- Totals -->
                <tr style="background:var(--surface-2);font-weight:700;">
                  <td style="padding:9px 16px;font-size:13px;color:var(--ink);">Total DCF Value</td>
                  <td colspan="2"></td>
                  <td style="text-align:right;padding:9px 16px;font-family:monospace;font-size:14px;color:var(--blue-ink);font-weight:700;">
                    {{ fmtCell(dcfData.total_dcf) }}
                  </td>
                </tr>
              </tbody>
            </table>
            <!-- DCF bridge: pre-terminal vs terminal split -->
            <div style="padding:12px 16px;border-top:1px solid var(--line);display:flex;gap:16px;">
              <div>
                <p style="font-size:10px;color:var(--faint);text-transform:uppercase;letter-spacing:.05em;margin-bottom:2px;">PV of FCFs</p>
                <p style="font-size:13px;font-weight:700;font-family:monospace;color:var(--blue-ink);">{{ fmtCell(dcfData.pre_terminal_pv) }}</p>
              </div>
              <div style="width:1px;background:var(--blue-soft);"></div>
              <div>
                <p style="font-size:10px;color:var(--faint);text-transform:uppercase;letter-spacing:.05em;margin-bottom:2px;">PV of Terminal</p>
                <p style="font-size:13px;font-weight:700;font-family:monospace;color:var(--k4);">{{ fmtCell(dcfData.terminal_pv) }}</p>
              </div>
              <div style="width:1px;background:var(--blue-soft);"></div>
              <div>
                <p style="font-size:10px;color:var(--faint);text-transform:uppercase;letter-spacing:.05em;margin-bottom:2px;">Terminal % of Total</p>
                <p style="font-size:13px;font-weight:700;font-family:monospace;color:var(--mute);">
                  {{ dcfData.total_dcf > 0 ? Math.round(dcfData.terminal_pv / dcfData.total_dcf * 100) : 0 }}%
                </p>
              </div>
            </div>
          </div>

          <!-- Method breakdown + year P&L summary -->
          <div style="display:flex;flex-direction:column;gap:16px;">

            <!-- Method breakdown table -->
            <div style="background:var(--card);border:1px solid var(--line);border-radius:12px;overflow:hidden;">
              <div style="padding:14px 20px;border-bottom:1px solid var(--line);">
                <p style="font-size:13px;font-weight:700;color:var(--ink);margin:0;">Method Breakdown</p>
                <p style="font-size:11px;color:var(--mute);margin-top:2px;">Last year as base for multiples</p>
              </div>
              <table style="width:100%;border-collapse:collapse;">
                <thead>
                  <tr style="background:var(--blue-soft);">
                    <th style="text-align:left;font-size:11px;color:var(--mute);padding:8px 16px;text-transform:uppercase;letter-spacing:.05em;">Method</th>
                    <th style="text-align:right;font-size:11px;color:var(--mute);padding:8px 16px;text-transform:uppercase;letter-spacing:.05em;">Base</th>
                    <th style="text-align:right;font-size:11px;color:var(--mute);padding:8px 16px;text-transform:uppercase;letter-spacing:.05em;">Multiple</th>
                    <th style="text-align:right;font-size:11px;color:var(--mute);padding:8px 16px;text-transform:uppercase;letter-spacing:.05em;">Value</th>
                    <th style="text-align:right;font-size:11px;color:var(--mute);padding:8px 16px;text-transform:uppercase;letter-spacing:.05em;">Wt.</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="row in methodBreakdownRows" :key="row.key"
                    style="border-bottom:1px solid var(--line);">
                    <td style="padding:9px 16px;font-size:12px;display:flex;align-items:center;gap:6px;">
                      <span :style="`width:8px;height:8px;border-radius:50%;background:${row.color};display:inline-block;`"></span>
                      <span style="color:var(--mute);">{{ row.label }}</span>
                    </td>
                    <td style="text-align:right;padding:9px 16px;font-family:monospace;font-size:12px;color:var(--mute);">{{ fmtCell(row.base) }}</td>
                    <td style="text-align:right;padding:9px 16px;font-family:monospace;font-size:12px;color:var(--mute);">{{ row.multiple }}</td>
                    <td style="text-align:right;padding:9px 16px;font-family:monospace;font-size:13px;font-weight:600;"
                      :style="`color:${row.color};`">{{ fmtCell(row.value) }}</td>
                    <td style="text-align:right;padding:9px 16px;font-size:12px;color:var(--mute);">{{ row.weight.toFixed(1) }}%</td>
                  </tr>
                  <tr style="background:var(--surface-2);font-weight:700;">
                    <td style="padding:9px 16px;font-size:13px;color:var(--k4);" colspan="3">Blended Valuation</td>
                    <td style="text-align:right;padding:9px 16px;font-family:monospace;font-size:14px;color:var(--k4);font-weight:700;">{{ fmtCell(blendedValue) }}</td>
                    <td style="text-align:right;padding:9px 16px;font-size:12px;color:var(--faint);">100%</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <!-- Year-by-year P&L for context -->
            <div style="background:var(--card);border:1px solid var(--line);border-radius:12px;overflow:hidden;">
              <div style="padding:14px 20px;border-bottom:1px solid var(--line);">
                <p style="font-size:13px;font-weight:700;color:var(--ink);margin:0;">Annual P&L Context</p>
                <p style="font-size:11px;color:var(--mute);margin-top:2px;">Key metrics used in valuation</p>
              </div>
              <div style="overflow-x:auto;">
                <table style="width:100%;border-collapse:collapse;min-width:400px;">
                  <thead>
                    <tr style="background:var(--blue-soft);">
                      <th style="text-align:left;font-size:11px;color:var(--mute);padding:8px 16px;text-transform:uppercase;letter-spacing:.05em;min-width:160px;">Metric</th>
                      <th v-for="yr in years" :key="yr"
                        style="text-align:right;font-size:12px;font-weight:700;color:var(--amber-ink);padding:8px 14px;white-space:nowrap;min-width:100px;">
                        FY {{ yr }}
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="row in plContextRows" :key="row.key"
                      style="border-bottom:1px solid var(--line);"
                      :style="row.isTotal ? 'background:var(--surface-2);font-weight:700;' : ''">
                      <td style="padding:8px 16px;font-size:12px;"
                        :style="`color:${row.isTotal ? 'var(--ink)' : 'var(--mute)'};`">{{ row.label }}</td>
                      <td v-for="yr in years" :key="yr"
                        style="text-align:right;padding:8px 14px;font-family:monospace;font-size:12px;white-space:nowrap;"
                        :style="`color:${plContextColor(row, yr)};`">
                        {{ fmtCell(yearBuckets[yr]?.[row.key] ?? 0) }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>

        <!-- ── SENSITIVITY TABLE ── -->
        <div style="background:var(--card);border:1px solid var(--line);border-radius:12px;overflow:hidden;margin-bottom:28px;">
          <div style="padding:14px 20px;border-bottom:1px solid var(--line);">
            <p style="font-size:13px;font-weight:700;color:var(--ink);margin:0;">DCF Sensitivity Analysis</p>
            <p style="font-size:11px;color:var(--mute);margin-top:2px;">
              Discount rate (rows) vs. Perpetual growth rate (columns) — highlighted cell = base case
            </p>
          </div>
          <div style="overflow-x:auto;padding:16px 20px;">
            <table style="border-collapse:collapse;">
              <thead>
                <tr>
                  <th style="padding:8px 16px;font-size:11px;color:var(--faint);text-align:center;border-bottom:1px solid var(--line);border-right:1px solid var(--line);">
                    Disc. Rate ↓ / Growth →
                  </th>
                  <th v-for="(gl, ci) in sensitivity.growth_labels" :key="ci"
                    style="padding:8px 16px;font-size:12px;font-weight:600;text-align:right;border-bottom:1px solid var(--line);white-space:nowrap;min-width:110px;"
                    :style="`color:${ci === sensitivity.base_col ? 'var(--amber-ink)' : 'var(--mute)'};`">
                    g = {{ gl }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, ri) in sensitivity.rows" :key="ri"
                  style="border-bottom:1px solid var(--line);">
                  <td style="padding:8px 16px;font-size:12px;font-weight:600;text-align:center;border-right:1px solid var(--line);white-space:nowrap;"
                    :style="`color:${ri === sensitivity.base_row ? 'var(--amber-ink)' : 'var(--mute)'};`">
                    r = {{ row.rate }}%
                  </td>
                  <td v-for="(val, ci) in row.cols" :key="ci"
                    style="padding:8px 16px;font-family:monospace;font-size:13px;text-align:right;white-space:nowrap;"
                    :style="`
                      background:${ri === sensitivity.base_row && ci === sensitivity.base_col ? 'var(--blue-soft)' : 'transparent'};
                      color:${sensitivityColor(val)};
                      border:${ri === sensitivity.base_row && ci === sensitivity.base_col ? '1px solid #6366f1' : 'none'};
                      border-radius:${ri === sensitivity.base_row && ci === sensitivity.base_col ? '4px' : '0'};
                      font-weight:${ri === sensitivity.base_row && ci === sensitivity.base_col ? 700 : 400};
                    `">
                    {{ fmtCell(val) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div style="padding:10px 20px;border-top:1px solid var(--line);display:flex;align-items:center;gap:8px;">
            <span style="width:12px;height:12px;background:var(--blue-soft);border:1px solid #6366f1;border-radius:2px;display:inline-block;"></span>
            <span style="font-size:11px;color:var(--faint);">Base case: discount rate {{ assumptions.cost_of_equity_pct.toFixed(1) }}% · growth {{ assumptions.perpetual_growth_rate_pct.toFixed(1) }}%</span>
          </div>
        </div>

        <!-- ── FOOTNOTES ── -->
        <div style="background:var(--card);border:1px solid var(--line);border-radius:12px;padding:16px 20px;">
          <p style="font-size:11px;font-weight:700;color:var(--faint);text-transform:uppercase;letter-spacing:.06em;margin-bottom:10px;">Methodology Notes</p>
          <ul style="list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:6px;">
            <li style="font-size:12px;color:var(--faint);">
              <span style="color:var(--blue-ink);margin-right:6px;">◆</span>
              <strong style="color:var(--mute);">DCF:</strong>
              Free Cash Flow = Net Profit + Depreciation &amp; Amortisation − CAPEX. Terminal value uses Gordon Growth Model:
              FCF × (1 + g) / (r − g). All future cash flows discounted at the cost of equity ({{ assumptions.cost_of_equity_pct.toFixed(1) }}%).
            </li>
            <li style="font-size:12px;color:var(--faint);">
              <span style="color:var(--green-ink);margin-right:6px;">◆</span>
              <strong style="color:var(--mute);">Revenue Multiple:</strong>
              Last study year total revenue × {{ assumptions.rev_multiplier }}x. Suitable for early-stage or high-growth companies.
            </li>
            <li style="font-size:12px;color:var(--faint);">
              <span style="color:var(--amber-ink);margin-right:6px;">◆</span>
              <strong style="color:var(--mute);">EBITDA Multiple:</strong>
              Last study year EBITDA after the ECL provision × {{ assumptions.ebitda_multiplier }}x. Industry standard for mature NBFIs.
            </li>
            <li style="font-size:12px;color:var(--faint);">
              <span style="color:var(--k4);margin-right:6px;">◆</span>
              <strong style="color:var(--mute);">P/BV Multiple:</strong>
              Last study year book equity × {{ assumptions.pbv_multiplier }}x. Derived from end-of-year balance sheet (Total Assets − Total Liabilities).
            </li>
            <li style="font-size:12px;color:var(--faint);">
              <span style="color:var(--blue-ink);margin-right:6px;">◆</span>
              <strong style="color:var(--mute);">Blended Value:</strong>
              Weighted average of the four methods. DCF weight ({{ assumptions.dcf_weight.toFixed(1) }}%) is auto-computed as 100% minus the three multiplier weights set in Study Setup.
            </li>
          </ul>
        </div>

      </div><!-- /px-6 -->
    </div>
  </ZaveroLayout>
</template>

<script setup>
import { computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'

const props = defineProps({
  company:      { type: Object, required: true },
  study:        { type: Object, required: true },
  assumptions:  { type: Object, required: true },
  yearBuckets:  { type: Object, default: () => ({}) },
  years:        { type: Array,  default: () => [] },
  dcfData:      { type: Object, default: () => ({}) },
  methods:      { type: Array,  default: () => [] },
  blendedValue: { type: Number, default: 0 },
  sensitivity:  { type: Object, default: () => ({ rows: [], growth_labels: [], base_row: 2, base_col: 2 }) },
})

// ── Formatting ───────────────────────────────────────────────────────────────
function fmtCell(v) {
  if (v === null || v === undefined) return '—'
  const n = Math.round(v)
  if (n === 0) return '—'
  return n.toLocaleString('en-US')
}
function fmtVal(v) {
  if (!v) return '—'
  const n = Math.abs(Math.round(v))
  if (n >= 1_000_000_000) return (v / 1_000_000_000).toFixed(2) + ' B'
  if (n >= 1_000_000)     return (v / 1_000_000).toFixed(1) + ' M'
  if (n >= 1_000)         return (v / 1_000).toFixed(0) + ' K'
  return Math.round(v).toLocaleString('en-US')
}

// ── Assumption pills ─────────────────────────────────────────────────────────
const assumptionPills = computed(() => [
  { label: 'Cost of Equity',      value: props.assumptions.cost_of_equity_pct.toFixed(1) + '%' },
  { label: 'Perpetual Growth',    value: props.assumptions.perpetual_growth_rate_pct.toFixed(1) + '%' },
  { label: 'Revenue Multiple',    value: props.assumptions.rev_multiplier + 'x  (' + props.assumptions.rev_weight.toFixed(0) + '%)' },
  { label: 'EBITDA Multiple',     value: props.assumptions.ebitda_multiplier + 'x  (' + props.assumptions.ebitda_weight.toFixed(0) + '%)' },
  { label: 'P/BV Multiple',       value: props.assumptions.pbv_multiplier + 'x  (' + props.assumptions.pbv_weight.toFixed(0) + '%)' },
  { label: 'DCF Weight',          value: props.assumptions.dcf_weight.toFixed(1) + '%  (auto)' },
])

// ── Method breakdown rows for the table ─────────────────────────────────────
const methodBreakdownRows = computed(() => {
  const lastYear = props.years.at(-1)
  const lb = props.yearBuckets[lastYear] ?? {}
  const m = props.methods

  const dcf    = m.find(x => x.key === 'dcf')
  const rev    = m.find(x => x.key === 'rev')
  const ebitda = m.find(x => x.key === 'ebitda')
  const pbv    = m.find(x => x.key === 'pbv')

  return [
    { key: 'dcf',    label: 'DCF',             color: '#3b82f6', base: props.dcfData.total_dcf,  multiple: '—',                                              value: dcf?.value    ?? 0, weight: dcf?.weight    ?? 0 },
    { key: 'rev',    label: 'Revenue',          color: '#22c55e', base: lb.total_revenue ?? 0,    multiple: props.assumptions.rev_multiplier + 'x',           value: rev?.value    ?? 0, weight: rev?.weight    ?? 0 },
    // the multiple is on the EBITDA after the ECL (ValuationController::buildYearBuckets): the income statement shows
    // the ECL below EBITDA, the valuation stays as it was before that change
    { key: 'ebitda', label: 'EBITDA after ECL', color: '#f59e0b', base: lb.ebitda_after_ecl ?? 0, multiple: props.assumptions.ebitda_multiplier + 'x',      value: ebitda?.value ?? 0, weight: ebitda?.weight ?? 0 },
    { key: 'pbv',    label: 'P/BV (Equity)',    color: '#a78bfa', base: lb.last_equity   ?? 0,    multiple: props.assumptions.pbv_multiplier + 'x',           value: pbv?.value    ?? 0, weight: pbv?.weight    ?? 0 },
  ]
})

// ── P&L context rows ─────────────────────────────────────────────────────────
const plContextRows = [
  { key: 'total_revenue',      label: 'Total Revenue',       isTotal: false },
  { key: 'ebitda',             label: 'EBITDA',              isTotal: false, signColor: true },
  { key: 'net_profit',         label: 'Net Profit',          isTotal: true,  signColor: true },
  { key: 'last_equity',        label: 'Book Equity (EoY)',   isTotal: false },
  { key: 'last_portfolio',     label: 'Loan Portfolio (EoY)',isTotal: false },
]

function plContextColor(row, yr) {
  const v = props.yearBuckets[yr]?.[row.key] ?? 0
  if (row.signColor) return v >= 0 ? '#22c55e' : '#ef4444'
  if (row.key === 'total_revenue') return '#60a5fa'
  return '#94a3b8'
}

// ── Sensitivity heatmap coloring ─────────────────────────────────────────────
function sensitivityColor(val) {
  const base = props.dcfData.total_dcf
  if (!base || base === 0) return '#94a3b8'
  const ratio = val / base
  if (ratio >= 1.15) return '#22c55e'
  if (ratio >= 1.05) return '#86efac'
  if (ratio >= 0.95) return '#94a3b8'
  if (ratio >= 0.85) return '#fca5a5'
  return '#ef4444'
}
</script>