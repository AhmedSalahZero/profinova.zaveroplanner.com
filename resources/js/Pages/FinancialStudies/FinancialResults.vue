<template>
  <Head :title="`Financial Results — ${study.name}`" />
  <ZaveroLayout legacy>
    <template #subnav>
      <StudyBar :company-id="company.id" :study-id="study.id" :study-name="study.name" current-page="results" :streams="revenueStreams" :statuses="sectionStatuses" />
    </template>


    <div class="min-h-screen" style="background:var(--bg); color:var(--ink);">

      <!-- ── HEADER ── -->
      <div style="background:var(--bg); border-bottom:1px solid var(--line);">
        <div class="max-w-full mx-auto px-6 py-5">
          <a :href="`/companies/${company.id}/financial-studies/${study.id}/opening-balance`"
            style="display:inline-flex;align-items:center;gap:6px;font-size:13px;color:var(--mute);text-decoration:none;margin-bottom:12px;"
            onmouseover="this.style.color='var(--ink)'" onmouseout="this.style.color='var(--mute)'">
            ← Back to Opening Balance
          </a>

          <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:16px;">
            <div>
              <h1 style="font-size:22px;font-weight:700;color:var(--ink);">📊 Financial Results</h1>
              <p style="color:var(--mute);font-size:13px;margin-top:4px;">
                {{ company.name }} · {{ study.name }} · {{ study.duration_years }}-Year Projection · {{ study.study_currency }}
              </p>
            </div>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">

              <!-- Granularity toggle -->
              <div style="display:flex;background:var(--card);border:1px solid var(--line);border-radius:8px;overflow:hidden;">
                <button v-for="g in ['Monthly','Annual']" :key="g" @click="granularity = g"
                  :style="`padding:7px 16px;font-size:12px;font-weight:600;border:none;cursor:pointer;transition:all .15s;
                    background:${granularity===g?'#0e7490':'transparent'};color:${granularity===g?'#fff':'var(--mute)'};`">
                  {{ g }}
                </button>
              </div>

              <!-- Enter Actuals link -->
              <a :href="`/companies/${company.id}/financial-studies/${study.id}/actuals`"
                style="display:flex;align-items:center;gap:6px;background:#7c3aed;color:#fff;border-radius:8px;padding:8px 16px;font-size:13px;font-weight:600;text-decoration:none;">
                ✏️ Enter Actuals
              </a>

              <!-- Variance link -->
              <a :href="`/companies/${company.id}/financial-studies/${study.id}/variance`"
                style="display:flex;align-items:center;gap:6px;background:#1d4ed8;color:#fff;border-radius:8px;padding:8px 16px;font-size:13px;font-weight:600;text-decoration:none;">
                📊 Actual vs Budget
              </a>

              <!-- Export -->
              <a :href="`/companies/${company.id}/financial-studies/${study.id}/results/export`"
                style="display:flex;align-items:center;gap:6px;background:var(--green-soft);color:var(--ink);border-radius:8px;padding:8px 16px;font-size:13px;font-weight:600;text-decoration:none;">
                ⬇ Export
              </a>

              <!-- Valuation — only for 3+ year studies -->
              <a v-if="study.duration_years >= 3"
                :href="`/companies/${company.id}/financial-studies/${study.id}/valuation`"
                style="display:flex;align-items:center;gap:6px;background:var(--blue-soft);border:1px solid #6366f1;color:var(--blue-ink);border-radius:8px;padding:8px 16px;font-size:13px;font-weight:600;text-decoration:none;">
                💎 Valuation
              </a>
            </div>
          </div>
        </div>
      </div>

      <div class="max-w-full px-6 py-6">

        <!-- ── EXECUTIVE SUMMARY TABLE ── -->
        <div style="background:var(--card);border:1px solid var(--line);border-radius:12px;overflow:hidden;margin-bottom:24px;">
          <div style="padding:14px 20px;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;">
            <div>
              <p style="font-size:13px;font-weight:700;color:var(--ink);margin:0;">Executive Summary</p>
              <p style="font-size:11px;color:var(--mute);margin-top:2px;">All figures in {{ study.study_currency }} · {{ study.duration_years }}-Year Projection</p>
            </div>
            <span style="font-size:11px;color:var(--faint);background:var(--card);border-radius:6px;padding:4px 10px;">
              {{ studyYearColumns.length }} {{ studyYearColumns.length === 1 ? 'year' : 'years' }}
            </span>
          </div>
          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;min-width:600px;">
              <thead>
                <tr style="background:var(--card);">
                  <th style="text-align:left;font-size:11px;color:var(--mute);padding:10px 20px;position:sticky;left:0;background:var(--card);z-index:10;min-width:220px;text-transform:uppercase;letter-spacing:.05em;">
                    Metric
                  </th>
                  <th v-for="yc in studyYearColumns" :key="yc.key"
                    style="text-align:right;font-size:13px;font-weight:700;color:var(--amber-ink);padding:10px 18px;white-space:nowrap;min-width:120px;">
                    {{ yc.label }}
                  </th>
                  <th style="text-align:right;font-size:13px;font-weight:700;color:var(--mute);padding:10px 18px;white-space:nowrap;min-width:120px;border-left:1px solid var(--line);">
                    {{ studyYearColumns.length === 1 ? 'Total' : 'Total / Avg' }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <template v-for="row in execSummaryRows" :key="row.key ?? row.section ?? row.spacerKey">
                  <!-- Band header -->
                  <tr v-if="row.isBand" style="background:var(--surface-2);">
                    <td :colspan="2 + studyYearColumns.length"
                      style="padding:10px 20px 4px;font-size:10px;font-weight:700;color:var(--faint);text-transform:uppercase;letter-spacing:.08em;position:sticky;left:0;">
                      {{ row.label }}
                    </td>
                  </tr>
                  <!-- Spacer -->
                  <tr v-else-if="row.isSpacer" style="height:4px;"><td :colspan="2 + studyYearColumns.length"></td></tr>
                  <!-- Data row -->
                  <tr v-else
                    :style="`border-bottom:1px solid var(--line);${row.isTotal ? 'background:var(--card);font-weight:700;' : ''}`">
                    <td style="padding:10px 20px;font-size:13px;position:sticky;left:0;z-index:5;"
                      :style="`background:${row.isTotal ? 'var(--surface-2)' : 'var(--surface-2)'};color:${row.isTotal ? 'var(--ink)' : 'var(--mute)'};`">
                      {{ row.label }}
                    </td>
                    <!-- Per-year cells -->
                    <td v-for="(yc, yi) in studyYearColumns" :key="yc.key"
                      style="text-align:right;padding:10px 18px;font-family:monospace;font-size:13px;white-space:nowrap;">
                      <span :style="`color:${execCellColor(yc.key, row)};`">{{ fmtCell(getExecVal(yc.key, row)) }}</span>
                      <!-- YoY badge — only if multi-year and not first year and growth makes sense -->
                      <span v-if="yi > 0 && !row.noYoY && studyYearColumns.length > 1"
                        :style="`font-size:10px;margin-left:4px;color:${yoyColor(yc.key, studyYearColumns[yi-1].key, row)};`">
                        {{ yoyBadge(yc.key, studyYearColumns[yi-1].key, row) }}
                      </span>
                    </td>
                    <!-- Total / Avg cell -->
                    <td style="text-align:right;padding:10px 18px;font-family:monospace;font-size:13px;white-space:nowrap;border-left:1px solid var(--line);"
                      :style="`color:${execTotalColor(row)};`">
                      {{ fmtCell(getExecTotal(row)) }}
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ── STATEMENT TABS ── -->
        <div style="display:flex;gap:4px;margin-bottom:20px;border-bottom:1px solid var(--line);">
          <button v-for="tab in statementTabs" :key="tab.key" @click="activeStatement = tab.key"
            :style="`padding:10px 20px;font-size:16px;font-weight:600;border:none;cursor:pointer;
              border-bottom:2px solid ${activeStatement===tab.key?'#3b82f6':'transparent'};
              background:transparent;color:${activeStatement===tab.key?'var(--ink)':'var(--blue-ink)'};transition:all .15s;`">
            {{ tab.label }}
          </button>
        </div>

        <!-- ══ INCOME STATEMENT ══ -->
        <div v-show="activeStatement==='income'" style="background:var(--card);border:1px solid var(--line);border-radius:12px;overflow:hidden;">
          <div style="padding:16px 20px;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;">
            <div>
              <p style="font-size:14px;font-weight:700;color:var(--ink);">Income Statement (P&L)</p>
              <p style="font-size:12px;color:var(--blue-ink);margin-top:2px;">All figures in {{ study.study_currency }} — {{ granularity }} view</p>
            </div>
            <button @click="expandAllStreams = !expandAllStreams"
              style="font-size:12px;color:var(--mute);background:var(--card);border:1px solid var(--line);border-radius:6px;padding:5px 12px;cursor:pointer;">
              {{ expandAllStreams ? '▲ Collapse All' : '▼ Expand All' }}
            </button>
          </div>
          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;" :style="granularity==='Monthly'?'min-width:1800px':''">
              <thead>
                <tr style="background:var(--card);">
                  <th style="text-align:left;font-size:12px;color:var(--mute);padding:10px 20px;position:sticky;left:0;background:var(--card);z-index:10;width:260px;min-width:260px;">
                    Line Item
                  </th>
                  <th v-for="col in displayColumns" :key="col.key"
                    style="text-align:right;font-size:14px;font-weight:700;color:var(--amber-ink);padding:10px 16px;white-space:nowrap;min-width:110px;">
                    {{ col.label }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in incomeStatementRows" :key="ri">
                  <tr v-if="row.spacer" style="height:6px;"><td :colspan="1+displayColumns.length"></td></tr>
                  <tr v-else-if="row.section" style="background:var(--card);">
                    <td style="padding:8px 20px;font-size:14px;font-weight:700;color:color-mix(in srgb, var(--cyan) 72%, var(--ink));text-transform:uppercase;letter-spacing:.06em;position:sticky;left:0;background:var(--card);z-index:5;">
                      {{ row.section }}
                    </td>
                    <td v-for="col in displayColumns" :key="col.key" style="padding:8px 16px;"></td>
                  </tr>
                  <tr v-else-if="row.groupHeader"
                    style="background:var(--surface-2);cursor:pointer;border-bottom:1px solid var(--line);"
                    @click="toggleGroup(row.groupKey)">
                    <td style="padding:8px 20px;font-size:14px;font-weight:600;color:var(--ink);position:sticky;left:0;background:var(--surface-2);z-index:5;display:flex;align-items:center;gap:8px;">
                      <span style="font-size:10px;color:var(--faint);">{{ expandedGroups[row.groupKey] ? '▼' : '▶' }}</span>
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayColumns" :key="col.key"
                      style="text-align:right;padding:8px 16px;font-family:monospace;font-size:14px;color:color-mix(in srgb, var(--cyan) 72%, var(--ink));font-weight:600;">
                      {{ fmtCell(getVal(col.key, row.totalKey)) }}
                    </td>
                  </tr>
                  <tr v-else-if="row.streamDetail"
                    v-show="expandedGroups[row.groupKey]"
                    style="border-bottom:1px solid var(--line);">
                    <td style="padding:7px 20px 7px 36px;font-size:14px;color:color-mix(in srgb, var(--cyan) 72%, var(--ink));position:sticky;left:0;background:var(--card);z-index:5;">
                      · {{ row.label }}
                    </td>
                    <td v-for="col in displayColumns" :key="col.key"
                      style="text-align:right;padding:7px 16px;font-family:monospace;font-size:14px;color:var(--ink);background:var(--card);">
                      {{ fmtCell(getVal(col.key, row.key)) }}
                    </td>
                  </tr>
                  <tr v-else
                    style="border-bottom:1px solid var(--line);"
                    :style="row.isTotal?'background:var(--surface-2);font-weight:700;':''">
                    <td style="padding:9px 20px;font-size:13px;position:sticky;left:0;z-index:5;"
                      :style="`background:${row.isTotal?'var(--surface-2)':'var(--surface-2)'};
                               color:${row.isTotal?'var(--ink)':'var(--ink)'};
                               font-size:${row.isSubTotal?'12px':'14px'};`">
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayColumns" :key="col.key"
                      style="text-align:right;padding:9px 16px;font-family:monospace;white-space:nowrap;"
                      :style="`font-size:${row.isSubTotal?'12px':'14px'};
                               color:${cellColor(col.key, row.key, row.isTotal)};
                               font-weight:${row.isTotal?700:400};`">
                      {{ fmtCell(getVal(col.key, row.key)) }}
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══ BALANCE SHEET ══ -->
        <div v-show="activeStatement==='balance'" style="background:var(--card);border:1px solid var(--line);border-radius:12px;overflow:hidden;">
          <div style="padding:16px 20px;border-bottom:1px solid var(--line);">
            <p style="font-size:14px;font-weight:700;color:var(--ink);">Balance Sheet</p>
            <p style="font-size:12px;color:var(--blue-ink);margin-top:2px;">End-of-month positions in {{ study.study_currency }}</p>
          </div>
          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;" :style="granularity==='Monthly'?'min-width:1800px':''">
              <thead>
                <tr style="background:var(--card);">
                  <th style="text-align:left;font-size:12px;color:var(--mute);padding:10px 20px;position:sticky;left:0;background:var(--card);z-index:10;width:260px;min-width:260px;">Line Item</th>
                  <th v-for="col in displayColumns" :key="col.key"
                    style="text-align:right;font-size:14px;font-weight:700;color:var(--amber-ink);padding:10px 16px;white-space:nowrap;min-width:110px;">
                    {{ col.label }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in balanceSheetRows" :key="ri">
                  <tr v-if="row.spacer" style="height:6px;"><td :colspan="1+displayColumns.length"></td></tr>
                  <tr v-else-if="row.section" style="background:var(--card);">
                    <td style="padding:8px 20px;font-size:14px;font-weight:700;color:color-mix(in srgb, var(--cyan) 72%, var(--ink));text-transform:uppercase;letter-spacing:.06em;position:sticky;left:0;background:var(--card);z-index:5;">
                      {{ row.section }}
                    </td>
                    <td v-for="col in displayColumns" :key="col.key" style="padding:8px;"></td>
                  </tr>

                  <!-- Collapsible group header (Other Debtors / Other Creditors) -->
                  <tr v-else-if="row.isBsGroup"
                    style="border-bottom:1px solid var(--line);cursor:pointer;"
                    @click="toggleGroup(row.groupKey)">
                    <td style="padding:9px 20px;font-size:14px;position:sticky;left:0;z-index:5;background:var(--surface-2);color:var(--ink);display:flex;align-items:center;gap:8px;">
                      <span style="font-size:10px;color:var(--faint);">{{ expandedGroups[row.groupKey] ? '▼' : '▶' }}</span>
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayColumns" :key="col.key"
                      style="text-align:right;padding:9px 16px;font-family:monospace;font-size:14px;white-space:nowrap;background:var(--surface-2);"
                      :style="`color:${bsCellColor(col.key, row.key, false)};`">
                      {{ fmtCell(getVal(col.key, row.key)) }}
                    </td>
                  </tr>

                  <!-- Regular / sub-stream / total rows -->
                  <tr v-else-if="row.isTotal || row.isSubStream || row.key === 'bs_check' || !allZero(row.key)"
                    style="border-bottom:1px solid var(--line);" :style="row.isTotal?'font-weight:700;background:var(--surface-2);':''">
                    <td style="padding:9px 20px;font-size:14px;position:sticky;left:0;z-index:5;"
                      :style="`background:${row.isTotal?'var(--surface-2)':'var(--surface-2)'};
                               color:${row.isTotal?'var(--ink)':(row.isSubStream?'color-mix(in srgb, var(--cyan) 72%, var(--ink))':'var(--ink)')};
                               font-size:${row.isSubStream?'12px':'14px'};
                               padding-left:${row.isSubStream?'40px':'20px'};`">
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayColumns" :key="col.key"
                      style="text-align:right;padding:9px 16px;font-family:monospace;white-space:nowrap;"
                      :style="`font-size:${row.isSubStream?'14px':'14px'};
                               color:${row.isSubStream?'color-mix(in srgb, var(--cyan) 72%, var(--ink))':bsCellColor(col.key, row.key, row.isTotal)};`">
                      {{ fmtCell(getVal(col.key, row.key)) }}
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══ CASH FLOW ══ -->
        <div v-show="activeStatement==='cashflow'" style="background:var(--card);border:1px solid var(--line);border-radius:12px;overflow:hidden;">
          <div style="padding:16px 20px;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;">
            <div>
              <p style="font-size:14px;font-weight:700;color:var(--ink);">Cash Flow Statement</p>
              <p style="font-size:12px;color:var(--blue-ink);margin-top:2px;">Monthly cash movements in {{ study.study_currency }}</p>
            </div>
            <button
              @click="Object.keys(cfSectionOpen).forEach(k => { cfSectionOpen[k] = !Object.values(cfSectionOpen).every(v => v) })"
              style="font-size:12px;color:var(--ink);background:var(--card);border:1px solid var(--line);border-radius:6px;padding:5px 12px;cursor:pointer;">
              {{ Object.values(cfSectionOpen).every(v => v) ? '▲ Collapse All' : '▼ Expand All' }}
            </button>
          </div>
          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;" :style="granularity==='Monthly'?'min-width:1800px':''">
              <thead>
                <tr style="background:var(--card);">
                  <th style="text-align:left;font-size:12px;color:var(--mute);padding:10px 20px;position:sticky;left:0;background:var(--card);z-index:10;width:260px;min-width:260px;">Line Item</th>
                  <th v-for="col in displayColumns" :key="col.key"
                    style="text-align:right;font-size:14px;font-weight:700;color:var(--amber-ink);padding:10px 16px;white-space:nowrap;min-width:110px;">
                    {{ col.label }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in cashFlowRows" :key="ri">
                  <!-- Spacer — hidden when its section is collapsed -->
                  <tr v-if="row.spacer && (!row.cfSection || cfSectionOpen[row.cfSection])" style="height:6px;">
                    <td :colspan="1+displayColumns.length"></td>
                  </tr>

                  <!-- Collapsible Section Header -->
                  <tr v-else-if="row.cfSectionHeader"
                    style="background:var(--card);cursor:pointer;"
                    @click="cfSectionOpen[row.cfSectionKey] = !cfSectionOpen[row.cfSectionKey]">
                    <td style="padding:8px 20px;font-size:14px;font-weight:700;color:color-mix(in srgb, var(--cyan) 72%, var(--ink));text-transform:uppercase;letter-spacing:.06em;position:sticky;left:0;background:var(--card);z-index:5;display:flex;align-items:center;gap:8px;">
                      <span style="font-size:11px;color:var(--faint);min-width:12px;">{{ cfSectionOpen[row.cfSectionKey] ? '▼' : '▶' }}</span>
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayColumns" :key="col.key" style="padding:8px;background:var(--card);"></td>
                  </tr>

                  <!-- Editable row: Extra Equity Injection — only shown when section open + Monthly view -->
                  <tr v-else-if="row.isEditable && granularity === 'Monthly' && cfSectionOpen[row.cfSection ?? 'policy']"
                    style="border-bottom:1px solid var(--line);background:var(--surface-2);">
                    <td style="padding:9px 20px;font-size:14px;color:var(--blue-ink);font-weight:600;position:sticky;left:0;background:var(--surface-2);z-index:5;">
                      {{ row.label }}
                      <span style="font-size:10px;color:var(--faint);margin-left:6px;">✏️ editable</span>
                    </td>
                    <td v-for="col in displayColumns" :key="col.key"
                      style="padding:6px 8px;text-align:right;">
                      <input
                        type="text"
                        inputmode="numeric"
                        v-model="equityRaw[col.key]"
                        @blur="onEquityBlur(col.key, $event)"
                        @focus="onEquityFocus(col.key, $event)"
                        style="width:100%;text-align:right;background:var(--surface-2);border:1px solid var(--line);border-radius:4px;
                               color:var(--blue-ink);font-family:monospace;font-size:13px;padding:4px 6px;"
                        placeholder="0"
                      />
                    </td>
                  </tr>

                  <!-- Editable row in Annual view: show as read-only summed value -->
                  <tr v-else-if="row.isEditable && granularity === 'Annual' && cfSectionOpen[row.cfSection ?? 'policy']"
                    style="border-bottom:1px solid var(--line);">
                    <td style="padding:9px 20px;font-size:14px;color:var(--blue-ink);font-weight:600;position:sticky;left:0;background:var(--surface-2);z-index:5;">
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayColumns" :key="col.key"
                      style="text-align:right;padding:9px 16px;font-family:monospace;font-size:14px;color:var(--blue-ink);">
                      {{ fmtCell(getEquityAnnual(col)) }}
                    </td>
                  </tr>

                  <!-- Regular row — hidden when section is collapsed or all-zero -->
                  <tr v-else-if="!row.spacer && !row.cfSectionHeader && (!row.cfSection || cfSectionOpen[row.cfSection]) && (row.isTotal || row.isPolicyBlock || row.isLiveODA || row.isLiveNet || row.isLiveCum || row.isLiveBegin || !allZero(row.key))"
                    style="border-bottom:1px solid var(--line);"
                    :style="row.isTotal ? 'font-weight:700;background:var(--surface-2);' : (row.isPolicyBlock ? 'background:var(--card);' : '')">
                    <td style="padding:9px 20px;font-size:14px;position:sticky;left:0;z-index:5;"
                      :style="`background:${row.isTotal ? 'var(--surface-2)' : (row.isPolicyBlock ? 'var(--card)' : 'var(--surface-2)')};
                               color:${row.isTotal ? 'var(--amber-ink)' : (row.isPolicyBlock ? 'var(--mute)' : 'var(--ink)')};
                               padding-left:${row.isIndented ? '36px' : '20px'};`">
                      {{ row.label }}
                    </td>
                    <!-- Live Extra ODA Withdrawal: recalculates as user types equity injection -->
                    <template v-if="row.isLiveODA">
                      <td v-for="col in displayColumns" :key="col.key"
                        style="text-align:right;padding:9px 16px;font-family:monospace;font-size:14px;white-space:nowrap;"
                        :style="`color:${cfCellColor(getLiveExtraODA(col.key))};font-weight:400;`">
                        {{ fmtCell(getLiveExtraODA(col.key)) }}
                      </td>
                    </template>
                    <!-- Live Net Cash After Policy: recalculates as user types equity injection -->
                    <template v-else-if="row.isLiveNet">
                      <td v-for="col in displayColumns" :key="col.key"
                        style="text-align:right;padding:9px 16px;font-family:monospace;font-size:14px;white-space:nowrap;"
                        :style="`color:${cfCellColor(getLiveNetAfterPolicy(col.key))};font-weight:700;`">
                        {{ fmtCell(getLiveNetAfterPolicy(col.key)) }}
                      </td>
                    </template>
                    <!-- Live Cumulative Cash (Ending): chained month-by-month -->
                    <template v-else-if="row.isLiveCum">
                      <td v-for="col in displayColumns" :key="col.key"
                        style="text-align:right;padding:9px 16px;font-family:monospace;font-size:14px;white-space:nowrap;"
                        :style="`color:${cfCellColor(getLiveCumulative(col.key))};font-weight:700;`">
                        {{ fmtCell(getLiveCumulative(col.key)) }}
                      </td>
                    </template>
                    <!-- Live Beginning Balance: previous month's live ending cash -->
                    <template v-else-if="row.isLiveBegin">
                      <td v-for="col in displayColumns" :key="col.key"
                        style="text-align:right;padding:9px 16px;font-family:monospace;font-size:14px;white-space:nowrap;"
                        :style="`color:${cfCellColor(getLiveBeginBalance(col.key))};font-weight:400;`">
                        {{ fmtCell(getLiveBeginBalance(col.key)) }}
                      </td>
                    </template>
                    <!-- All other rows: read from backend monthly data -->
                    <template v-else>
                      <td v-for="col in displayColumns" :key="col.key"
                        style="text-align:right;padding:9px 16px;font-family:monospace;font-size:14px;white-space:nowrap;"
                        :style="`color:${cfCellColor(cfDisplayVal(col.key, row.key, row.isOutflow))};
                                 font-weight:${row.isTotal ? 700 : 400};`">
                        {{ fmtCell(cfDisplayVal(col.key, row.key, row.isOutflow)) }}
                      </td>
                    </template>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>

          <!-- Save Extra Equity button (only meaningful in Monthly view) -->
          <div v-if="granularity === 'Monthly'" style="padding:16px 20px;border-top:1px solid var(--line);display:flex;align-items:center;gap:12px;">
            <button @click="saveEquityInjections" :disabled="equitySaving"
              style="background:var(--blue-soft);border:1px solid #6366f1;color:var(--blue-ink);font-size:13px;font-weight:600;
                     padding:8px 20px;border-radius:8px;cursor:pointer;display:flex;align-items:center;gap:6px;">
              <span v-if="equitySaving">Saving…</span>
              <span v-else>💾 Save Equity Injections</span>
            </button>
            <span v-if="equitySaveMsg" style="font-size:12px;color:var(--green-ink);">{{ equitySaveMsg }}</span>
          </div>
        </div>

        <!-- ══ ODA STATEMENT ══ -->
        <div v-show="activeStatement==='oda'" style="background:var(--card);border:1px solid var(--line);border-radius:12px;overflow:hidden;margin-top:0;">
          <div style="padding:16px 20px;border-bottom:1px solid var(--line);">
            <p style="font-size:14px;font-weight:700;color:var(--ink);">ODAs Statement</p>
            <p style="font-size:12px;color:var(--blue-ink);margin-top:2px;">ODA facility movements in {{ study.study_currency }}</p>
          </div>
          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;" :style="granularity==='Monthly'?'min-width:1800px':''">
              <thead>
                <tr style="background:var(--card);">
                  <th style="text-align:left;font-size:12px;color:var(--mute);padding:10px 20px;position:sticky;left:0;background:var(--card);z-index:10;width:260px;min-width:260px;">Line Item</th>
                  <th v-for="col in displayColumns" :key="col.key"
                    style="text-align:right;font-size:14px;font-weight:700;color:var(--amber-ink);padding:10px 16px;white-space:nowrap;min-width:110px;">
                    {{ col.label }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in odaStatementRows" :key="ri">
                  <tr v-if="row.spacer" style="height:6px;"><td :colspan="1+displayColumns.length"></td></tr>
                  <tr v-else style="border-bottom:1px solid var(--line);" :style="row.isTotal ? 'font-weight:700;background:var(--surface-2);' : ''">
                    <td style="padding:9px 20px;font-size:14px;position:sticky;left:0;z-index:5;"
                      :style="`background:${row.isTotal ? 'var(--surface-2)' : 'var(--surface-2)'};
                               color:${row.isTotal ? 'var(--ink)' : 'var(--ink)'};`">
                      {{ row.label }}
                    </td>
                    <td v-for="col in displayColumns" :key="col.key"
                      style="text-align:right;padding:9px 16px;font-family:monospace;font-size:14px;white-space:nowrap;"
                      :style="`color:${cfCellColor(cfDisplayVal(col.key, row.key, row.isOutflow))};
                               font-weight:${row.isTotal ? 700 : 400};`">
                      {{ fmtCell(cfDisplayVal(col.key, row.key, row.isOutflow)) }}
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══ RATIO ANALYSIS ══ -->
        <div v-show="activeStatement==='ratios'">

          <!-- Summary cards with sparklines -->
          <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px;margin-bottom:24px;">
            <div v-for="rc in ratioCards" :key="rc.key"
              style="background:var(--card);border:1px solid var(--line);border-radius:12px;padding:16px;">
              <div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:8px;">
                <div>
                  <p style="font-size:10px;color:var(--ink);text-transform:uppercase;letter-spacing:.06em;margin-bottom:4px;">{{ rc.category }}</p>
                  <p style="font-size:12px;color:var(--ink);margin:0;">{{ rc.label }}</p>
                </div>
                <span style="font-size:10px;padding:2px 8px;border-radius:4px;"
                  :style="`background:${rc.badgeBg};color:${rc.badgeColor};`">
                  {{ rc.badge }}
                </span>
              </div>
              <p style="font-size:22px;font-weight:700;font-family:monospace;margin:4px 0 6px;"
                :style="`color:${rc.valueColor};`">
                {{ rc.displayVal }}
              </p>
              <!-- Sparkline — only for multi-year studies -->
              <div v-if="studyYearColumns.length > 1"
                style="display:flex;align-items:flex-end;gap:3px;height:24px;margin-top:6px;">
                <div v-for="yc in studyYearColumns" :key="yc.key"
                  style="flex:1;border-radius:2px 2px 0 0;min-height:3px;"
                  :style="`height:${ratioSparkHeight(rc.key, yc.key)}%;background:${rc.sparkColor};opacity:0.7;`">
                </div>
              </div>
              <p v-if="rc.hint" style="font-size:10px;color:var(--faint);margin-top:6px;">{{ rc.hint }}</p>
            </div>
          </div>

          <!-- Detail table -->
          <div style="background:var(--card);border:1px solid var(--line);border-radius:12px;overflow:hidden;">
            <div style="padding:14px 20px;border-bottom:1px solid var(--line);">
              <p style="font-size:13px;font-weight:500;color:var(--ink);margin:0;">Year-by-Year Ratio Detail</p>
              <p style="font-size:11px;color:var(--ink);margin-top:2px;">All percentages are annualised · % figures shown to 1 decimal</p>
            </div>
            <div style="overflow-x:auto;">
              <table style="width:100%;border-collapse:collapse;min-width:500px;">
                <thead>
                  <tr style="background:var(--card);">
                    <th style="text-align:left;font-size:14px;color:var(--line);padding:10px 20px;position:sticky;left:0;background:var(--card);z-index:10;min-width:260px;text-transform:uppercase;letter-spacing:.05em;">
                      Ratio
                    </th>
                    <th v-for="yc in studyYearColumns" :key="yc.key"
                      style="text-align:right;font-size:13px;font-weight:500;color:var(--amber-ink);padding:10px 18px;white-space:nowrap;min-width:110px;">
                      {{ yc.label }}
                    </th>
                    <th style="text-align:right;font-size:13px;color:var(--faint);padding:10px 18px;white-space:nowrap;border-left:1px solid var(--line);min-width:100px;">
                      Benchmark
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="row in ratioTableRows" :key="row.key ?? row.band ?? row.spacerKey">
                    <tr v-if="row.isBand" style="background:var(--surface-2);">
                      <td :colspan="2 + studyYearColumns.length"
                        style="padding:10px 20px 4px;font-size:14px;font-weight:500;color:var(--amber-ink);text-transform:uppercase;letter-spacing:.08em;position:sticky;left:0;">
                        {{ row.label }}
                      </td>
                    </tr>
                    <tr v-else-if="row.isSpacer" style="height:4px;">
                      <td :colspan="2 + studyYearColumns.length"></td>
                    </tr>
                    <tr v-else style="border-bottom:1px solid var(--line);">
                      <td style="padding:9px 20px;font-weight:400;font-size:14px;color:var(--ink);position:sticky;left:0;background:var(--card);z-index:5;">
                        {{ row.label }}
                      </td>
                      <td v-for="yc in studyYearColumns" :key="yc.key"
                        style="text-align:right;padding:9px 18px;font-family:monospace;font-size:15px;white-space:nowrap;"
                        :style="`color:${ratioDetailColor(row, yc.key)};`">
                        {{ fmtRatio(getRatioVal(row, yc.key), row.fmt) }}
                      </td>
                      <td style="text-align:right;padding:9px 18px;font-size:11px;white-space:nowrap;border-left:1px solid var(--line);color:var(--faint);">
                        {{ row.benchmark ?? '—' }}
                      </td>
                    </tr>
                  </template>
                </tbody>
              </table>
            </div>
          </div>

        </div><!-- /ratios -->

      </div><!-- /px-6 -->
    </div>
  </ZaveroLayout>
</template>

<script setup>
import { ref, computed, reactive, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import StudyBar from '@/Components/Zavero/StudyBar.vue'

const props = defineProps({
  company:                { type: Object, required: true },
  study:                  { type: Object, required: true },
  revenueStreams:         { type: Array,  default: () => [] },
  sectionStatuses:        { type: Object, default: () => ({}) },
  studyMonths:            { type: Array,  default: () => [] },
  monthly:                { type: Object, default: () => ({}) },
  kpis:                   { type: Object, default: () => ({}) },
  expenseLines:           { type: Array,  default: () => [] },
  manpowerDeptLines:      { type: Array,  default: () => [] },
  extraEquityInjections:  { type: Object, default: () => ({}) },  // { 'YYYY-MM': amount }
})

// ── State ─────────────────────────────────────────────────────────────────────
const granularity      = ref('Monthly')
const activeStatement  = ref('income')
const expandAllStreams  = ref(false)
const equitySaving     = ref(false)
const equitySaveMsg    = ref('')

// Local copy of equity injections so user can edit without re-fetching
const equityInjections = reactive({ ...props.extraEquityInjections })

// Per-group expanded state
const expandedGroups = reactive({})
function toggleGroup(key) { expandedGroups[key] = !expandedGroups[key] }

// Cash Flow section collapse state — all open by default
const cfSectionOpen = reactive({
  operating:  true,
  investing:  true,
  financing:  true,
  policy:     true,
})

watch(expandAllStreams, (val) => {
  for (const key of Object.keys(expandedGroups)) expandedGroups[key] = val
})

const statementTabs = [
  { key: 'income',   label: '📊 Income Statement' },
  { key: 'balance',  label: '🏦 Balance Sheet' },
  { key: 'cashflow', label: '💸 Cash Flow' },
  { key: 'oda',      label: '🏦 ODAs Statement' },
  { key: 'ratios',   label: '📐 Ratio Analysis' },
]

// ── Display columns ─────────────────────────────────────────────────────────
const displayColumns = computed(() => {
  if (granularity.value === 'Monthly') {
    return props.studyMonths.map(ym => ({ key: ym, label: formatMonth(ym) }))
  }
  const years = {}
  for (const ym of props.studyMonths) {
    const year = ym.substring(0, 4)
    years[year] = ym
  }
  return Object.entries(years).map(([year, lastYm]) => ({
    key: 'year_' + year, label: 'FY ' + year, year, lastYm,
  }))
})

// ── Value lookup ────────────────────────────────────────────────────────────
function getVal(colKey, rowKey) {
  if (!rowKey) return 0
  if (colKey.startsWith('year_')) {
    const year = colKey.substring(5)
    if (rowKey.startsWith('bs_') || rowKey.startsWith('oda_')) {
      // B/S and ODA Statement rows: take last month of year (stock value)
      const lastYm = props.studyMonths.filter(ym => ym.startsWith(year)).at(-1)
      return lastYm ? (props.monthly[lastYm]?.[rowKey] ?? 0) : 0
    }
    let sum = 0
    for (const ym of props.studyMonths) {
      if (ym.startsWith(year)) sum += (props.monthly[ym]?.[rowKey] ?? 0)
    }
    return sum
  }
  return props.monthly[colKey]?.[rowKey] ?? 0
}

// Annual sum of user-entered equity injections
function getEquityAnnual(col) {
  if (!col.year) return 0
  let sum = 0
  for (const ym of props.studyMonths) {
    if (ym.startsWith(col.year)) sum += (equityInjections[ym] ?? 0)
  }
  return sum
}

// ── Equity injection editing ─────────────────────────────────────────────────

// equityRaw:        what v-model binds to — the string the user sees while typing
//                   (can be "71640300" while typing, "71,640,300" after blur)
// equityInjections: parsed numeric values used for calculation + saving
const equityRaw = reactive({})

// Initialise from props
for (const ym of props.studyMonths) {
  const v = props.extraEquityInjections[ym] ?? 0
  equityInjections[ym] = v
  equityRaw[ym]        = v > 0 ? Math.round(v).toLocaleString('en-US') : ''
}

function onEquityFocus(ym, event) {
  // Strip commas so user can type a plain number
  const v = equityInjections[ym] || 0
  equityRaw[ym]      = v > 0 ? String(Math.round(v)) : ''
  event.target.value = equityRaw[ym]
  event.target.select()
}

function onEquityBlur(ym) {
  // Parse whatever the user typed, store numeric, reformat display
  const raw = String(equityRaw[ym] ?? '').replace(/,/g, '').replace(/[^0-9]/g, '')
  const v   = parseInt(raw, 10) || 0
  equityInjections[ym] = v
  equityRaw[ym]        = v > 0 ? Math.round(v).toLocaleString('en-US') : ''
}

// ── Single unified live cash chain ───────────────────────────────────────────
// ALL policy-related rows (beginning balance, extra ODA, net after policy,
// cumulative ending) derive from ONE computed that walks months in order.
// This guarantees that month N's beginning balance is always month N-1's
// correct ending balance — no stale backend values anywhere in the chain.
//
// Per month the logic is:
//   beginBal          = previous month's endingCash (or opening cash for month 1)
//   pureBase          = beginBal + cf_net_change - backendEquity - backendODA + settlement - interest
//                       cf_net_change already includes backendEquity (inside cf_net_financing),
//                       backendODA, the ODA settlement and the surplus interest (inside cf_net_operating).
//                       We strip them so the user's live equity input replaces them cleanly.
//   userEquity        = equityInjections[ym] (user-entered, reactive)
//   settlement        = min(max(0, pureBase + userEquity - minCash), ODA owed)
//   shortfall         = max(0, minCash - (pureBase + userEquity - settlement + interest))
//   liveODA           = shortfall  (ODA covers whatever equity didn't cover)
//   endingCash        = pureBase + userEquity - settlement + interest + liveODA

const liveChain = computed(() => {
  const cumulative   = {}   // ending cash per month
  const beginBalance = {}   // beginning cash per month
  const extraODA     = {}   // live extra ODA withdrawal per month

  let runningCash = null

  for (const ym of props.studyMonths) {
    const r = props.monthly[ym]
    if (!r) {
      cumulative[ym] = 0; beginBalance[ym] = 0; extraODA[ym] = 0
      runningCash = 0
      continue
    }

    // Beginning balance
    const beginBal = runningCash !== null
      ? runningCash
      : (r['cf_cash_beginning_balance'] ?? 0)
    beginBalance[ym] = beginBal

    // Strip backend injections → pure CF base (operating + investing + financing)
    const backendEquity = r['cf_extra_equity_injection'] ?? 0
    const backendODA    = r['cf_extra_oda_withdrawal']   ?? 0
    // Also strip backend ODA settlement outflow (it reduces netChange)
    const backendOdaSettlement = Math.abs(r['cf_oda_settlements'] ?? 0)  // stored negative
    // and the surplus cash interest: the server works it out after the settlement (phase 5)
    const backendInterest = r['cf_surplus_cash_interest'] ?? 0
    const netChange     = r['cf_net_change']             ?? 0
    const pureBase      = beginBal + netChange - backendEquity - backendODA + backendOdaSettlement - backendInterest

    // Policy — mirrors CashFlowBuilder logic exactly:
    //   1. Always add user equity
    //   2. Surplus above minCash → settles ODA (cash is clamped back to minCash)
    //   3. The month's surplus cash interest (the server's figure: the page does not work it out again)
    //   4. Shortfall below minCash → extra ODA withdrawal at the month end covers the gap
    const minCash       = r['cf_min_cash_balance'] ?? 0
    // What is owed on the ODA, as CashFlowBuilder settles it: the balance at the START of the month and this month's
    // drawdowns for the ODA-funded disbursements (phase 5, as Vero). Before, the drawdowns of the month were kept.
    const odaOwed = (r['oda_beginning_balance'] ?? 0)
      + (r['direct_factoring_oda_received'] ?? 0)
      + (r['consumer_finance_oda_received'] ?? 0)
      + (r['micro_finance_oda_received'] ?? 0)
    const userEquity    = equityInjections[ym] || 0
    const netWithEquity = pureBase + userEquity

    let liveODA      = 0
    let endingCash   = netWithEquity

    if (netWithEquity > minCash && odaOwed > 0) {
      // Surplus → settle ODA, cash drops back toward minCash
      const surplus      = netWithEquity - minCash
      const odaSettled   = Math.min(surplus, odaOwed)
      endingCash         = netWithEquity - odaSettled
    }
    endingCash += backendInterest
    if (endingCash < minCash) {
      // Shortfall → extra ODA covers the gap
      liveODA    = minCash - endingCash
      endingCash = minCash
    }

    extraODA[ym]   = liveODA
    cumulative[ym] = endingCash
    runningCash    = endingCash
  }

  return { cumulative, beginBalance, extraODA }
})

function getLiveExtraODA(ym)      { return liveChain.value.extraODA[ym]     ?? 0 }
function getLiveCumulative(ym)    { return liveChain.value.cumulative[ym]   ?? 0 }
function getLiveNetAfterPolicy(ym){ return liveChain.value.cumulative[ym]   ?? 0 }
function getLiveBeginBalance(ym)  { return liveChain.value.beginBalance[ym] ?? 0 }

function saveEquityInjections() {
  equitySaving.value  = true
  equitySaveMsg.value = ''

  router.post(
    route('company.financial-studies.results.extra-equity', {
      company: props.company.id,
      study:   props.study.id,
    }),
    { injections: { ...equityInjections } },
    {
      preserveScroll: false,
      preserveState:  false,
      onSuccess: () => {
        equitySaveMsg.value = '✓ Saved'
        equitySaving.value  = false
      },
      onError: (errors) => {
        equitySaveMsg.value = '✗ Save failed — check console'
        console.error('saveEquityInjections errors:', errors)
        equitySaving.value  = false
      },
      onFinish: () => {
        equitySaving.value = false
      },
    }
  )
}

// ── Formatting ──────────────────────────────────────────────────────────────
function fmtCell(v) {
  if (v === null || v === undefined) return '—'
  const n = Math.round(v)
  if (n === 0) return '—'
  return n.toLocaleString('en-US')
}
function formatMonth(ym) {
  if (!ym) return ''
  const [y, m] = ym.split('-')
  const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
  return (months[parseInt(m)-1] ?? m) + ' \'' + y.substring(2)
}

// ── Cell colors ─────────────────────────────────────────────────────────────
function cellColor(colKey, rowKey, isTotal) {
  const v = getVal(colKey, rowKey)
  if (!isTotal) return v < 0 ? '#ef4444' : '#cbd5e1'
  if (['net_profit','gross_profit','ebitda','ebit','ebt'].includes(rowKey)) {
    return v >= 0 ? '#22c55e' : '#ef4444'
  }
  if (rowKey === 'total_revenue') return '#FFA500'
  return '#e2e8f0'
}
function bsCellColor(colKey, rowKey, isTotal) {
  const v = getVal(colKey, rowKey)
  if (rowKey === 'bs_check') return Math.abs(v) < 1 ? '#22c55e' : '#ef4444'
  if (isTotal) return '#e2e8f0'
  return '#cbd5e1'
}
function cfDisplayVal(colKey, rowKey, isOutflow) {
  const v = getVal(colKey, rowKey)
  return isOutflow ? -Math.abs(v) : v
}
function cfCellColor(displayVal) {
  if (!displayVal || displayVal === 0) return '#475569'
  return displayVal < 0 ? '#ef4444' : '#22c55e'
}

// Returns true if a data row has zero value across every display column.
// Used to hide clutter rows on CF and BS — spacers, headers, totals are never hidden.
function allZero(rowKey) {
  if (!rowKey) return false
  return displayColumns.value.every(col => {
    const v = getVal(col.key, rowKey)
    return !v || Math.round(v) === 0
  })
}

// ── Study year columns (used by exec summary + ratio tables) ─────────────────
const studyYearColumns = computed(() => {
  const years = {}
  for (const ym of props.studyMonths) {
    const year = ym.substring(0, 4)
    if (!years[year]) years[year] = []
    years[year].push(ym)
  }
  return Object.entries(years).map(([year, months]) => ({
    key:    'year_' + year,
    label:  'FY ' + year,
    year,
    months,
    lastYm: months.at(-1),
  }))
})

// ── Helpers: sum a P&L key over a year's months ───────────────────────────────
function yearSum(yearKey, rowKey) {
  const yc = studyYearColumns.value.find(y => y.key === yearKey)
  if (!yc) return 0
  return yc.months.reduce((s, ym) => s + (props.monthly[ym]?.[rowKey] ?? 0), 0)
}
// Last month of year value (for stock/B/S rows)
function yearLast(yearKey, rowKey) {
  const yc = studyYearColumns.value.find(y => y.key === yearKey)
  if (!yc) return 0
  return props.monthly[yc.lastYm]?.[rowKey] ?? 0
}
// Average portfolio across a year's months
function yearAvgPortfolio(yearKey) {
  const yc = studyYearColumns.value.find(y => y.key === yearKey)
  if (!yc || yc.months.length === 0) return 0
  const s = yc.months.reduce((acc, ym) => acc + (props.monthly[ym]?.['bs_portfolio'] ?? 0), 0)
  return s / yc.months.length
}
// Average equity across a year's months
function yearAvgEquity(yearKey) {
  const yc = studyYearColumns.value.find(y => y.key === yearKey)
  if (!yc || yc.months.length === 0) return 0
  const s = yc.months.reduce((acc, ym) => {
    const ta = props.monthly[ym]?.['bs_total_assets']      ?? 0
    const tl = props.monthly[ym]?.['bs_total_liabilities'] ?? 0
    return acc + (ta - tl)
  }, 0)
  return s / yc.months.length
}
// Average total assets across a year's months
function yearAvgAssets(yearKey) {
  const yc = studyYearColumns.value.find(y => y.key === yearKey)
  if (!yc || yc.months.length === 0) return 0
  const s = yc.months.reduce((acc, ym) => acc + (props.monthly[ym]?.['bs_total_assets'] ?? 0), 0)
  return s / yc.months.length
}

// ── Executive Summary Table ───────────────────────────────────────────────────
const execSummaryRows = [
  { isBand: true, label: 'Profitability  (EGP)' },
  { label: 'Total Revenue',    key: 'total_revenue',    sumKey: 'total_revenue',    isTotal: false },
  { label: 'Gross Profit',     key: 'gross_profit',     sumKey: 'gross_profit',     isTotal: false, signColor: true },
  { label: 'EBITDA',           key: 'ebitda',           sumKey: 'ebitda',           isTotal: false, signColor: true },
  { label: 'Net Profit',       key: 'net_profit',       sumKey: 'net_profit',       isTotal: true,  signColor: true },
  { isSpacer: true, spacerKey: 'sp1' },
  { isBand: true, label: 'Portfolio & Risk  (EGP)' },
  { label: 'Peak Portfolio',   key: 'peak_portfolio',   bsKey: 'bs_portfolio',      isStock: true,  noYoY: false },
  { label: 'ECL Charge',       key: 'ecl_provision',    sumKey: 'ecl_provision',    isNegative: true },
  { label: 'Bank Funding Cost',key: 'bank_funding_cost',sumKey: 'bank_funding_cost',isNegative: true },
  { label: 'New Disbursements',key: 'new_disb',         sumKey: 'new_disbursements' },
  { isSpacer: true, spacerKey: 'sp2' },
  { isBand: true, label: 'Returns  (%)' },
  { label: 'Net Margin',       key: 'net_margin_pct',   isRatio: true, fmt: 'pct1', signColor: true, noYoY: true },
  { label: 'EBITDA Margin',    key: 'ebitda_margin_pct',isRatio: true, fmt: 'pct1', signColor: true, noYoY: true },
  { label: 'ROE',              key: 'roe_pct',          isRatio: true, fmt: 'pct1', signColor: true, noYoY: true },
  { label: 'ROA',              key: 'roa_pct',          isRatio: true, fmt: 'pct1', signColor: true, noYoY: true },
]

function getExecVal(yearKey, row) {
  if (row.isRatio) return calcRatioPct(row.key, yearKey)
  if (row.isStock)  return yearLast(yearKey, row.bsKey ?? 'bs_portfolio')
  if (row.sumKey)   return yearSum(yearKey, row.sumKey)
  return 0
}
function calcRatioPct(key, yearKey) {
  const rev = yearSum(yearKey, 'total_revenue')
  const np  = yearSum(yearKey, 'net_profit')
  const eb  = yearSum(yearKey, 'ebitda')
  const avg = yearAvgAssets(yearKey)
  const eq  = yearAvgEquity(yearKey)
  if (key === 'net_margin_pct')   return rev  ? (np / rev  * 100) : 0
  if (key === 'ebitda_margin_pct')return rev  ? (eb / rev  * 100) : 0
  if (key === 'roe_pct')          return eq   ? (np / eq   * 100) : 0
  if (key === 'roa_pct')          return avg  ? (np / avg  * 100) : 0
  return 0
}
function getExecTotal(row) {
  if (row.isRatio) {
    // Average across all years for ratios
    const vals = studyYearColumns.value.map(yc => calcRatioPct(row.key, yc.key))
    return vals.reduce((s, v) => s + v, 0) / (vals.length || 1)
  }
  if (row.isStock) {
    return yearLast(studyYearColumns.value.at(-1)?.key, row.bsKey ?? 'bs_portfolio')
  }
  if (row.sumKey) {
    return props.studyMonths.reduce((s, ym) => s + (props.monthly[ym]?.[row.sumKey] ?? 0), 0)
  }
  return 0
}
function execCellColor(yearKey, row) {
  const v = getExecVal(yearKey, row)
  if (row.isNegative) return '#ef4444'
  if (row.signColor)  return v >= 0 ? '#22c55e' : '#ef4444'
  if (row.key === 'total_revenue' || row.key === 'new_disb') return '#60a5fa'
  if (row.key === 'peak_portfolio') return '#f59e0b'
  return '#cbd5e1'
}
function execTotalColor(row) {
  const v = getExecTotal(row)
  if (row.isNegative) return '#ef4444'
  if (row.signColor)  return v >= 0 ? '#22c55e' : '#ef4444'
  if (row.key === 'total_revenue' || row.key === 'new_disb') return '#60a5fa'
  if (row.key === 'peak_portfolio') return '#f59e0b'
  return '#94a3b8'
}
function yoyBadge(thisKey, prevKey, row) {
  const curr = getExecVal(thisKey, row)
  const prev = getExecVal(prevKey, row)
  if (!prev || prev === 0) return ''
  const pct = Math.round((curr - prev) / Math.abs(prev) * 100)
  return (pct >= 0 ? '+' : '') + pct + '%'
}
function yoyColor(thisKey, prevKey, row) {
  const curr = getExecVal(thisKey, row)
  const prev = getExecVal(prevKey, row)
  if (!prev) return '#475569'
  const up = curr >= prev
  // For cost rows, going up is bad
  if (row.isNegative) return up ? '#ef4444' : '#22c55e'
  return up ? '#22c55e' : '#ef4444'
}

// ── Ratio Analysis ────────────────────────────────────────────────────────────
// Compute a ratio value for a given year column key
function getRatioVal(row, yearKey) {
  const rev   = yearSum(yearKey, 'total_revenue')
  const np    = yearSum(yearKey, 'net_profit')
  const gp    = yearSum(yearKey, 'gross_profit')
  const eb    = yearSum(yearKey, 'ebitda')
  const cos   = yearSum(yearKey, 'bank_funding_cost') + yearSum(yearKey, 'ecl_provision')
  const opex  = rev - gp  // gross_profit = rev - cos, so cos = rev - gp
  const ecl   = yearSum(yearKey, 'ecl_provision')
  const fund  = yearSum(yearKey, 'bank_funding_cost')
  const mp    = yearSum(yearKey, 'manpower_cost')
  const dep   = yearSum(yearKey, 'total_depreciation')
  const disb  = yearSum(yearKey, 'new_disbursements')
  const avgP  = yearAvgPortfolio(yearKey)
  const avgA  = yearAvgAssets(yearKey)
  const avgEq = yearAvgEquity(yearKey)
  const cash  = yearLast(yearKey, 'bs_cash')
  const oda   = yearLast(yearKey, 'bs_oda')
  const tl    = yearLast(yearKey, 'bs_total_liabilities')
  const eq    = yearLast(yearKey, 'bs_total_assets') - tl
  const eclRes= yearLast(yearKey, 'bs_ecl_reserve')
  const portf = yearLast(yearKey, 'bs_portfolio')
  const intInc= yearSum(yearKey, 'accrued_revenue')

  const safe = (n, d) => d && d !== 0 ? n / d : 0

  switch (row.key) {
    // Profitability
    case 'nim':           return safe(intInc, avgP) * 100
    case 'net_margin':    return safe(np,  rev)  * 100
    case 'ebitda_margin': return safe(eb,  rev)  * 100
    case 'gross_margin':  return safe(gp,  rev)  * 100
    case 'roe':           return safe(np,  avgEq) * 100
    case 'roa':           return safe(np,  avgA)  * 100
    // Portfolio quality
    case 'yield_portfolio': return safe(intInc, avgP) * 100
    case 'ecl_coverage':    return safe(eclRes, portf) * 100
    case 'ecl_to_revenue':  return safe(ecl, rev)  * 100
    case 'funding_spread':  return avgP ? (safe(intInc, avgP) - safe(fund, avgP)) * 100 : 0
    // Efficiency
    case 'cost_income':     return safe(opex, rev) * 100
    case 'mp_to_revenue':   return safe(mp,   rev) * 100
    case 'dep_to_revenue':  return safe(dep,  rev) * 100
    case 'cost_per_disb':   return disb ? ((mp + dep) / disb * 100) : 0  // bps
    // Liquidity
    case 'cash_ratio':      return safe(cash, oda > 0 ? oda : (tl || 1))
    case 'oda_utilisation': return safe(oda, avgP) * 100
    case 'cash_to_disb':    return disb ? (cash / (disb / 12)) : 0  // months of disbursements
    // Leverage
    case 'debt_equity':     return safe(tl,  eq > 0 ? eq : 1)
    case 'equity_mult':     return safe(avgA, avgEq > 0 ? avgEq : 1)
    case 'portf_equity':    return safe(portf, eq > 0 ? eq : 1)
    default: return 0
  }
}

// Format a ratio value
function fmtRatio(v, fmt) {
  if (v === null || v === undefined) return '—'
  const n = parseFloat(v)
  if (isNaN(n)) return '—'
  if (fmt === 'pct1')  return n.toFixed(1) + '%'
  if (fmt === 'x1')    return n.toFixed(1) + 'x'
  if (fmt === 'x2')    return n.toFixed(2) + 'x'
  if (fmt === 'mo')    return n.toFixed(1) + ' mo'
  if (fmt === 'bps')   return Math.round(n) + '%'
  return n.toFixed(1)
}

// Color logic for ratio detail cells
function ratioDetailColor(row, yearKey) {
  const v = getRatioVal(row, yearKey)
  if (!row.goodUp && !row.goodDown) return '#cbd5e1'
  if (row.goodUp)   return v >= 0 ? '#22c55e' : '#ef4444'
  if (row.goodDown) return v <= (row.goodThreshold ?? 50) ? '#22c55e' : '#f59e0b'
  return '#cbd5e1'
}

// Sparkline height for ratio cards (% of max across years)
function ratioSparkHeight(ratioKey, yearKey) {
  const row = ratioTableRows.find(r => r.key === ratioKey)
  if (!row) return 20
  const vals = studyYearColumns.value.map(yc => Math.abs(getRatioVal(row, yc.key)))
  const mx = Math.max(...vals, 0.001)
  const v  = Math.abs(getRatioVal(row, yearKey))
  return Math.max(10, Math.round(v / mx * 100))
}

// Get value for the last year — shown as headline in the ratio card
function ratioCardVal(ratioKey) {
  const row = ratioTableRows.find(r => r.key === ratioKey)
  if (!row) return 0
  const lastYc = studyYearColumns.value.at(-1)
  return lastYc ? getRatioVal(row, lastYc.key) : 0
}

const ratioTableRows = [
  { isBand: true, label: 'Profitability', band: 'b1' },
  { key: 'nim',           label: 'Net Interest Margin (NIM)',     fmt: 'pct1', benchmark: '> 4%',   goodUp: true  },
  { key: 'gross_margin',  label: 'Gross Profit Margin',           fmt: 'pct1', benchmark: '> 30%',  goodUp: true  },
  { key: 'ebitda_margin', label: 'EBITDA Margin',                 fmt: 'pct1', benchmark: '> 20%',  goodUp: true  },
  { key: 'net_margin',    label: 'Net Profit Margin',             fmt: 'pct1', benchmark: '> 10%',  goodUp: true  },
  { key: 'roe',           label: 'Return on Equity (ROE)',        fmt: 'pct1', benchmark: '> 12%',  goodUp: true  },
  { key: 'roa',           label: 'Return on Assets (ROA)',        fmt: 'pct1', benchmark: '> 2%',   goodUp: true  },
  { isSpacer: true, spacerKey: 'rs1' },
  { isBand: true, label: 'Portfolio Quality', band: 'b2' },
  { key: 'yield_portfolio',label: 'Yield on Portfolio',           fmt: 'pct1', benchmark: '> 12%',  goodUp: true  },
  { key: 'ecl_coverage',  label: 'ECL Reserve Coverage',         fmt: 'pct1', benchmark: '1–3%',              },
  { key: 'ecl_to_revenue',label: 'ECL Cost / Revenue',           fmt: 'pct1', benchmark: '< 8%',   goodDown: true, goodThreshold: 8 },
  { key: 'funding_spread',label: 'Interest Spread (NIM − Fund)', fmt: 'pct1', benchmark: '> 3%',   goodUp: true  },
  { isSpacer: true, spacerKey: 'rs2' },
  { isBand: true, label: 'Efficiency', band: 'b3' },
  { key: 'cost_income',   label: 'Cost-to-Income Ratio',         fmt: 'pct1', benchmark: '< 60%',  goodDown: true, goodThreshold: 60 },
  { key: 'mp_to_revenue', label: 'Manpower Cost / Revenue',      fmt: 'pct1', benchmark: '< 25%',  goodDown: true, goodThreshold: 25 },
  { key: 'dep_to_revenue',label: 'Depreciation / Revenue',       fmt: 'pct1', benchmark: '< 5%',   goodDown: true, goodThreshold: 5  },
  { isSpacer: true, spacerKey: 'rs3' },
  { isBand: true, label: 'Liquidity', band: 'b4' },
  { key: 'cash_ratio',    label: 'Cash Ratio (Cash / ST Liab)',  fmt: 'x2',   benchmark: '> 1.0x', goodUp: true  },
  { key: 'oda_utilisation',label: 'ODA Utilisation / Portfolio', fmt: 'pct1', benchmark: '< 30%',  goodDown: true, goodThreshold: 30 },
  { key: 'cash_to_disb',  label: 'Cash Cover (months disb.)',    fmt: 'mo',   benchmark: '> 1 mo', goodUp: true  },
  { isSpacer: true, spacerKey: 'rs4' },
  { isBand: true, label: 'Leverage & Capital', band: 'b5' },
  { key: 'debt_equity',   label: 'Debt-to-Equity',               fmt: 'x1',   benchmark: '< 4x'               },
  { key: 'equity_mult',   label: 'Equity Multiplier',            fmt: 'x1',   benchmark: '< 5x'               },
  { key: 'portf_equity',  label: 'Portfolio-to-Equity',          fmt: 'x1',   benchmark: '< 6x'               },
]

// Ratio summary cards (shown as header cards above the detail table)
const ratioCards = computed(() => {
  const lastYc = studyYearColumns.value.at(-1)
  if (!lastYc) return []

  const mk = (key, label, category, sparkColor, benchmark, goodUp) => {
    const row = ratioTableRows.find(r => r.key === key)
    if (!row) return null
    const v = getRatioVal(row, lastYc.key)
    const fmt = row.fmt
    const displayVal = fmtRatio(v, fmt)

    // Badge logic
    let badge = 'N/A', badgeBg = '#0C1829', badgeColor = '#64748b'
    if (benchmark) {
      // Simple heuristic: goodUp → green if positive
      const isGood = goodUp ? v > 0 : true
      badge = isGood ? '✓ On track' : '⚠ Review'
      badgeBg   = isGood ? '#052e16' : '#431407'
      badgeColor= isGood ? '#22c55e' : '#f97316'
    }

    const valueColor = goodUp
      ? (v >= 0 ? '#22c55e' : '#ef4444')
      : '#cbd5e1'

    return { key, label, category, displayVal, valueColor, badge, badgeBg, badgeColor, sparkColor, hint: row.benchmark }
  }

  return [
    mk('nim',           'Net Interest Margin',    'Profitability',      '#3b82f6', true, true),
    mk('cost_income',   'Cost-to-Income',         'Efficiency',         '#f59e0b', true, false),
    mk('ecl_coverage',  'ECL Coverage',           'Portfolio Quality',  '#f87171', false, false),
    mk('debt_equity',   'Debt-to-Equity',         'Leverage',          '#a78bfa', false, false),
    mk('yield_portfolio','Yield on Portfolio',    'Portfolio Quality',  '#22c55e', true, true),
    mk('cash_ratio',    'Cash Ratio',             'Liquidity',          '#06b6d4', true, true),
  ].filter(Boolean)
})

// ── Cost-center key helper ────────────────────────────────────────────────────
function ccKey(cc) {
  return (cc ?? '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '')
}

// ── Stream label map ─────────────────────────────────────────────────────────
const STREAM_LABELS = {
  leasing: 'Leasing', ijara_mortgage: 'Ijara Mortgage',
  direct_factoring: 'Direct Factoring', reverse_factoring: 'Reverse Factoring',
  portfolio_mortgage: 'Portfolio Mortgage', micro_finance: 'Microfinance',
  consumer_finance: 'Consumer Finance', sukuk: 'Sukuk',
}

// ── Income Statement rows ────────────────────────────────────────────────────
const incomeStatementRows = computed(() => {
  const streams = (props.revenueStreams ?? []).filter(s => s !== 'securitization')
  const hasSec  = (props.revenueStreams ?? []).includes('securitization')
  const rows = []

  function streamGroup(groupKey, totalKey, totalLabel, getStreamKey) {
    if (!(groupKey in expandedGroups)) expandedGroups[groupKey] = false
    rows.push({ groupHeader: true, groupKey, label: totalLabel, totalKey })
    for (const sk of streams) {
      rows.push({ streamDetail: true, groupKey, label: STREAM_LABELS[sk] ?? sk, key: getStreamKey(sk) })
    }
    rows.push({ spacer: true })
  }

  rows.push({ section: 'Revenue' })
  streamGroup('interest_income',  'accrued_revenue',  'Interest / Discount Income', sk => `${sk}_accrued_revenue`)
  rows.push({ label: '  Opening Balance — Portfolio Interest Income', key: 'ob_portfolio_interest_income' })
  rows.push({ label: '  Opening Balance — Corridor Change Gain / (Loss)', key: 'ob_corridor_change_gain_loss' })
  streamGroup('admin_fee_income', 'admin_fee_income', 'Administration Fee Income',  sk => `${sk}_admin_fee_income`)
  if ((props.revenueStreams ?? []).includes('micro_finance')) {
    rows.push({ label: '  Microfinance Setup Fees', key: 'micro_finance_setup_fee_income' })
  }
  rows.push({ label: '  Collection Revenue',           key: 'collection_revenue' })
  if (hasSec) {
    rows.push({ label: '  Securitization Gain / (Loss)', key: 'securitization_profit_loss' })
  }
  rows.push({ label: 'Total Revenue',                  key: 'total_revenue', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ section: 'Cost of Service' })
  streamGroup('bank_funding_cost', 'bank_funding_cost', 'Bank MTL Funding Cost', sk => `${sk}_bank_funding_cost`)
  rows.push({ label: '  Opening Balance — Portfolio Loan Interest',  key: 'ob_portfolio_loan_interest' })
  rows.push({ label: '  Opening Balance — Portfolio Loans Corridor Change (Gain) / Loss', key: 'ob_portfolio_loan_corridor_change' })

  // ODA cost: the group shows whenever a stream draws on the study's ODA (consumer finance and sukuk too), but only
  // direct factoring and microfinance have a line of their own. Round 3: consumer finance's line showed a schedule at
  // the page's rate, which did not add up to the total (the ODA's interest), so it is not shown.
  const odaStreams = streams.filter(s => ['direct_factoring','micro_finance','consumer_finance','sukuk'].includes(s))
  if (odaStreams.length > 0) {
    if (!('oda_funding_cost' in expandedGroups)) expandedGroups['oda_funding_cost'] = false
    rows.push({ groupHeader: true, groupKey: 'oda_funding_cost', label: 'ODA Funding Cost', totalKey: 'oda_funding_cost' })
    for (const sk of odaStreams.filter(s => ['direct_factoring','micro_finance'].includes(s))) {
      rows.push({ streamDetail: true, groupKey: 'oda_funding_cost', label: STREAM_LABELS[sk] ?? sk, key: `${sk}_oda_funding_cost` })
    }
    rows.push({ spacer: true })
  }

  if (hasSec) {
    rows.push({ label: '  Securitization Expense',     key: 'securitization_expense' })
    rows.push({ label: '  MTL Early Settlement Exp.',  key: 'settlement_expense' })
  }
  if (streams.includes('sukuk')) {
    rows.push({ label: '  Sukuk Custody Fee',          key: 'sukuk_custody_fee' })   // round 3: it was not booked
  }

  const cosMpLines = (props.manpowerDeptLines ?? []).filter(l => ccKey(l.cost_center) === 'cost_of_service')
  for (const ml of cosMpLines) {
    rows.push({ label: '  Salaries — ' + ml.dept_name, key: ml.key })
  }
  // the expenses of a cost-of-service category (phase 8)
  for (const el of (props.expenseLines ?? []).filter(l => l.cost_center === 'cost_of_service')) {
    rows.push({ label: '  ' + el.label, key: el.key })
  }

  rows.push({ label: 'Gross Profit', key: 'gross_profit', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ section: 'Operating Expenses' })
  const opexMpLines = (props.manpowerDeptLines ?? []).filter(l => ccKey(l.cost_center) !== 'cost_of_service')
  for (const ml of opexMpLines) {
    rows.push({ label: '  Salaries — ' + ml.dept_name, key: ml.key })
  }
  for (const el of (props.expenseLines ?? []).filter(l => l.cost_center !== 'cost_of_service')) {
    rows.push({ label: '  ' + el.label, key: el.key })
  }

  rows.push({ label: 'EBITDA', key: 'ebitda', isTotal: true })
  rows.push({ spacer: true })

  // ECL, depreciation and amortisation come after EBITDA (phase 8, the presentation both systems share)
  rows.push({ section: 'ECL, Depreciation & Amortisation' })
  streamGroup('ecl_provision', 'ecl_provision', 'ECL Provision', sk => `${sk}_ecl_provision`)
  if (hasSec) {
    rows.push({ label: '  ECL Release — Securitization', key: 'ecl_release_securitization' })
  }
  rows.push({ label: '  Opening Balance FA Dep.', key: 'dep_existing_fa' })
  rows.push({ label: '  New Assets Dep.',          key: 'dep_new_fa' })
  rows.push({ label: '  Total Depreciation',       key: 'total_depreciation' })
  rows.push({ label: '  Opening Balance — ROU Amortisation', key: 'ob_rou_amortisation' })
  rows.push({ label: 'EBIT',                       key: 'ebit', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ section: 'Other Items' })
  rows.push({ label: '  Surplus Cash Interest Income',               key: 'surplus_cash_interest_income' })
  rows.push({ label: '  Opening Balance — Dividend from Investment', key: 'ob_lt_invest_dividends' })
  rows.push({ label: '  FA Bank Loan Interest',                      key: 'fa_loan_interest_expense' })
  rows.push({ label: '  Opening Balance — Lease / ROU Interest',     key: 'ob_lease_rent_interest' })
  rows.push({ label: '  Sukuk Issuance Financing Cost',              key: 'sukuk_issuance_net_financing_cost' })
  rows.push({ label: 'EBT (Pre-Tax Profit)',         key: 'ebt', isTotal: true })
  rows.push({ spacer: true })
  rows.push({ label: '  Income Tax',   key: 'income_tax' })
  rows.push({ label: 'NET PROFIT',     key: 'net_profit', isTotal: true })

  return rows
})

// ── Balance Sheet rows ───────────────────────────────────────────────────────
// Dynamically built so that the Loan Portfolio section shows a per-stream
// breakdown of outstanding portfolio (only for active streams).
const BS_STREAM_LABELS = {
  leasing:            'Leasing',
  ijara_mortgage:     'Ijara Mortgage',
  direct_factoring:   'Direct Factoring',
  reverse_factoring:  'Reverse Factoring',
  portfolio_mortgage: 'Portfolio Mortgage',
  consumer_finance:   'Consumer Finance',
  sukuk:              'Sukuk',
  micro_finance:      'Microfinance',
}

const balanceSheetRows = computed(() => {
  const activeStreams = (props.revenueStreams ?? []).filter(s => s !== 'securitization')

  // Build per-stream portfolio sub-rows for active streams only
  const streamPortfolioRows = activeStreams
    .filter(sk => BS_STREAM_LABELS[sk])
    .map(sk => ({
      label:       `    ↳ ${BS_STREAM_LABELS[sk]}`,
      key:         `bs_portfolio_${sk}`,
      isSubStream: true,
    }))

  // ── Other Debtors: collapsible group — per-expense prepaid sub-rows ──
  if (!('bs_other_debtors' in expandedGroups)) expandedGroups['bs_other_debtors'] = false
  const otherDebtorSubRows = (props.expenseLines ?? [])
    .filter(el => el.bs_deb_key)
    .map(el => ({
      label:       `    ↳ ${el.label}`,
      key:         el.bs_deb_key,
      isSubStream: true,
    }))

  const otherDebtorRows = [
    {
      label:       '  Other Debtors (Prepaid Expenses)',
      key:         'bs_other_debtors',
      isBsGroup:   true,
      groupKey:    'bs_other_debtors',
    },
    ...( expandedGroups['bs_other_debtors'] ? [
      { label: '    ↳ Opening Balance Other Debtors', key: 'bs_ob_other_debtors', isSubStream: true },
      ...otherDebtorSubRows,
    ] : [] ),
  ]

  // ── Other Creditors: collapsible group — per-expense accrued sub-rows ──
  if (!('bs_other_creditors' in expandedGroups)) expandedGroups['bs_other_creditors'] = false
  const otherCreditorSubRows = (props.expenseLines ?? [])
    .filter(el => el.bs_cred_key)
    .map(el => ({
      label:       `    ↳ ${el.label}`,
      key:         el.bs_cred_key,
      isSubStream: true,
    }))

  const otherCreditorRows = [
    {
      label:       '  Other Creditors (Accrued Expenses)',
      key:         'bs_other_creditors',
      isBsGroup:   true,
      groupKey:    'bs_other_creditors',
    },
    ...( expandedGroups['bs_other_creditors'] ? [
      { label: '    ↳ Opening Balance Other Creditors', key: 'bs_ob_other_creditors', isSubStream: true },
      ...otherCreditorSubRows,
    ] : [] ),
  ]

  return [
    { section: 'Non-Current Assets' },
    { label: '  Gross Fixed Assets',        key: 'bs_gross_fa' },
    { label: '  Accumulated Depreciation',  key: 'bs_accum_dep' },
    { label: '  Net Fixed Assets',          key: 'bs_net_fa' },
    { label: '  Long-Term Investments',     key: 'bs_lt_investments' },
    { label: '  Other Long-Term Assets',    key: 'bs_other_lt_assets' },
    { label: '  Right-of-Use Assets',       key: 'bs_rou_assets' },
    { spacer: true },
    { section: 'Loan Portfolio' },
    { label: '  Outstanding Portfolio',                      key: 'bs_portfolio' },
    { label: '    ↳ Opening Balance — Portfolio Outstanding', key: 'bs_ob_portfolio', isSubStream: true },
    // Per-stream breakdown (indented sub-rows, shown only when streams are active)
    ...streamPortfolioRows,
    { label: '  (ECL Reserve)',             key: 'bs_ecl_reserve' },
    { label: '  Accrued Revenue (Non-Monthly Streams)',  key: 'bs_accrued_revenue' },
    { spacer: true },
    { section: 'Current Assets' },
    { label: '  Cash & Banks',              key: 'bs_cash' },
    // Other Debtors — collapsible with per-expense sub-rows
    ...otherDebtorRows,
    { label: '  Recoverable VAT (Expenses)',  key: 'bs_vat_recoverable' },
    { spacer: true },
    { label: 'TOTAL ASSETS',               key: 'bs_total_assets',      isTotal: true },
    { spacer: true },
    { section: 'Liabilities' },
    { label: '  Portfolio Funding Loans',   key: 'bs_portfolio_loans' },
    { label: '  ODA Facilities',            key: 'bs_oda' },
    { label: '  Deferred Revenue (DF+PM)',     key: 'bs_deferred_revenue' },
    { label: '  Sukuk Issuance Liability',  key: 'bs_sukuk_liability' },
    { label: '  Accrued Sukuk Distribution', key: 'bs_accrued_sukuk_dist' },
    { label: '  FA Bank Loan',              key: 'bs_fa_bank_loan' },
    { label: '  FA Supplier Payable',       key: 'bs_fa_supplier_payable' },
    { label: '  LT Bank Loans (Opening)',   key: 'bs_lt_bank_loans' },
    { label: '  Lease Rent Liabilities',    key: 'bs_lease_rent_liabilities' },
    { label: '  Other LT Liabilities',     key: 'bs_other_lt_liabilities' },
    { label: '  Corporate Tax Payable',     key: 'bs_tax_payable' },
    { label: '  Salary Tax Payable',        key: 'bs_salary_tax_payable' },
    { label: '  Social Ins. Payable',       key: 'bs_social_ins_payable' },
    { label: '  Withholding Tax Payable (Expenses)', key: 'bs_withhold_tax_payable' },
    { label: '  Employee Profit Share Payable',           key: 'bs_employee_profit_share_payable' },
    { label: '  Shareholders First Dividend Payable',     key: 'bs_shareholders_first_div_payable' },
    { label: '  Board of Directors Profit Share Payable', key: 'bs_board_profit_share_payable' },
    { label: '  Shareholders Dividend Payable',           key: 'bs_shareholders_div_payable' },
    { label: '  Accrued Bank Interest Payable',  key: 'bs_accrued_expense' },
   
    // Other Creditors — collapsible with per-expense sub-rows
    ...otherCreditorRows,
    { label: 'Total Liabilities',           key: 'bs_total_liabilities', isTotal: true },
    { spacer: true },
    { section: 'Shareholders Equity' },
    { label: '  Paid-up Capital',           key: 'bs_paid_up_capital' },
    { label: '  Extra Equity Injections',   key: 'bs_extra_equity_injections' },
    { label: '  Legal Reserve',             key: 'bs_legal_reserve' },
    { label: '  FRA Reserve',               key: 'bs_fra_reserve' },
    { label: '  General Reserve',           key: 'bs_general_reserve' },
    { label: '  Retained Earnings (B/F)',   key: 'bs_retained_earnings' },
    { label: '  Net Profit (Period)',        key: 'bs_net_profit_period' },
    { label: 'Total Equity',                key: 'bs_total_equity',      isTotal: true },
    { spacer: true },
    { label: 'TOTAL LIABILITIES & EQUITY',  key: 'bs_total_liab_equity', isTotal: true },
    { spacer: true },
    { label: '✓ Balance Check (should = 0)', key: 'bs_check' },
  ]
})

// ── Cash Flow rows ───────────────────────────────────────────────────────────
const cashFlowRows = computed(() => {
  const loanStreams = (props.revenueStreams ?? []).filter(s => s !== 'securitization')
  const hasSec      = (props.revenueStreams ?? []).includes('securitization')
  const odaStreams   = loanStreams.filter(s => ['direct_factoring','micro_finance','consumer_finance','sukuk'].includes(s))
  const hasSukuk     = loanStreams.includes('sukuk')

  const rows = []

  // ── Cash Beginning Balance ────────────────────────────────────────────
  rows.push({ label: 'Cash & Bank — Beginning Balance', key: 'cf_cash_beginning_balance', isLiveBegin: true })
  rows.push({ spacer: true })

  // ── OPERATING ACTIVITIES ─────────────────────────────────────────────
  rows.push({ cfSectionHeader: true, cfSectionKey: 'operating', label: 'Operating Activities' })

  // Surplus cash interest income — cash inflow
  rows.push({ label: '  Surplus Cash Interest Income', key: 'cf_surplus_cash_interest', cfSection: 'operating' })
  rows.push({ spacer: true, cfSection: 'operating' })

  // Collections — principal + interest per stream (admin fees split into a separate row below)
  // Direct Factoring: cash collected = face value only (discount fee is P&L accrual, not cash)
  // All other streams: principal repaid + interest cash collected
  for (const sk of loanStreams) {
    const label = sk === 'direct_factoring'
      ? '  Direct Factoring Collection (Face Value)'
      : sk === 'sukuk'
        ? '  Sukuk Distributions Received'   // round 3: the face value repaid is an investing cash flow
        : `  ${STREAM_LABELS[sk] ?? sk} Collection (Principal + Interest)`
    rows.push({ label, key: `cf_collection_${sk}`, cfSection: 'operating' })
  }
  if (hasSec) {
    rows.push({ label: '  Securitization Collections', key: 'collection_revenue', cfSection: 'operating' })
  }
  // Admin fees — all products combined into one summary row
  rows.push({ label: '  ↳ Admin Fee Collections (All Products)', key: 'cf_admin_fee_collection', cfSection: 'operating', isIndented: true })
  rows.push({ spacer: true, cfSection: 'operating' })

  // Disbursements (stored negative)
  // Direct Factoring: disbursement = net amount paid to client (face value minus discount fee)
  // (the sukuk bought is an investing cash flow, round 3)
  for (const sk of loanStreams.filter(s => s !== 'sukuk')) {
    const label = sk === 'direct_factoring'
      ? '  Direct Factoring Disbursement (Net of Discount Fee)'
      : `  ${STREAM_LABELS[sk] ?? sk} Disbursements`
    rows.push({ label, key: `cf_disbursement_${sk}`, cfSection: 'operating' })
  }
  rows.push({ spacer: true, cfSection: 'operating' })

  // Bank funding received
  for (const sk of loanStreams) {
    rows.push({ label: `  ${STREAM_LABELS[sk] ?? sk} Bank Loan Received`, key: `cf_bank_received_${sk}`, cfSection: 'operating' })
  }

  // ODA drawdowns received (stream)
  if (odaStreams.length > 0) {
    for (const sk of odaStreams) {
      rows.push({ label: `  ${STREAM_LABELS[sk] ?? sk} ODA Received`, key: `cf_oda_received_${sk}`, cfSection: 'operating' })
    }
  }
  rows.push({ spacer: true, cfSection: 'operating' })

  if (hasSec) {
    rows.push({ label: '  Securitization NPV Proceeds',              key: 'cf_securitization_npv',           cfSection: 'operating' })
    rows.push({ label: '  MTL Early Settlement Payment',             key: 'cf_securitization_mtl_principal', cfSection: 'operating' })
    rows.push({ label: '  MTL Early Settlement Expense Payment',     key: 'cf_securitization_settlement',    cfSection: 'operating' })
    rows.push({ label: '  Securitization Expense Paid',              key: 'cf_securitization_expense',       cfSection: 'operating' })
  }
  if (hasSukuk) {
    rows.push({ label: '  Sukuk Custody Fee Paid',                   key: 'cf_sukuk_custody_fee_paid',       cfSection: 'operating' })
  }

  // Bank funding payment (stored negative)
  rows.push({ label: '  Bank Funding Payment (Principal + Interest)', key: 'cf_bank_funding_payment', cfSection: 'operating' })

  // ODA Withdrawal — inflow (cash received from ODA facility drawdown)
  rows.push({ label: '  ODA Withdrawal', key: 'cf_extra_oda_withdrawal', cfSection: 'operating' })

  // ODA Settlements — outflow (stored negative)
  rows.push({ label: '  ODA Settlements', key: 'cf_oda_settlements', cfSection: 'operating' })

  rows.push({ label: '  Manpower — Net Salary Paid',          key: 'cf_manpower_paid',   cfSection: 'operating' })
  rows.push({ label: '  Salary Tax Paid (Prior Month)',       key: 'cf_salary_tax_paid', cfSection: 'operating' })
  rows.push({ label: '  Social Insurance Paid (Prior Month)', key: 'cf_social_ins_paid', cfSection: 'operating' })

  for (const el of (props.expenseLines ?? [])) {
    rows.push({ label: '  ' + el.label + ' (paid)', key: el.cf_key, cfSection: 'operating' })
  }
  rows.push({ label: '  Withholding Tax Paid (Expenses)', key: 'cf_withhold_tax_paid', cfSection: 'operating' })

  rows.push({ label: '  Tax Paid', key: 'cf_tax_paid', cfSection: 'operating' })
  rows.push({ label: '  OB Other Debtors Collected',          key: 'cf_ob_other_deb_settled',              cfSection: 'operating' })
  rows.push({ label: '  OB Other Creditors Paid',             key: 'cf_ob_other_cred_paid',    isOutflow: true, cfSection: 'operating' })
  rows.push({ label: '  Opening Balance — Portfolio Principal Collected', key: 'cf_ob_portfolio_principal_collected', cfSection: 'operating' })
  rows.push({ label: '  Opening Balance — Portfolio Interest Collected',  key: 'cf_ob_portfolio_interest_collected',  cfSection: 'operating' })
  rows.push({ label: '  Opening Balance — Corridor Change Gain / (Loss)', key: 'cf_ob_corridor_change',              cfSection: 'operating' })
  if ((props.revenueStreams ?? []).includes('micro_finance')) {
    rows.push({ label: '  Microfinance Setup Fees Collected', key: 'cf_micro_finance_setup_fee', cfSection: 'operating' })
  }
  rows.push({ label: 'Net Operating Cash Flow', key: 'cf_net_operating', isTotal: true })
  rows.push({ spacer: true })

  // ── INVESTING ACTIVITIES ─────────────────────────────────────────────
  rows.push({ cfSectionHeader: true, cfSectionKey: 'investing', label: 'Investing Activities' })
  rows.push({ label: '  CAPEX — FA Supplier Pmts',            key: 'cf_capex',                  cfSection: 'investing' })
  if (hasSukuk) {
    // round 3 (the user's decision): the sukuk bought and repaid are investing cash flows
    rows.push({ label: '  Sukuk Purchased',                     key: 'cf_sukuk_purchase',         cfSection: 'investing' })
    rows.push({ label: '  Sukuk Matured (Face Value)',          key: 'cf_sukuk_matured',          cfSection: 'investing' })
  }
  rows.push({ label: '  OB LT Investments Settled',           key: 'cf_ob_lt_invest_settled',   cfSection: 'investing' })
  rows.push({ label: '  Opening Balance — LT Investment Dividends', key: 'cf_ob_lt_invest_dividends', cfSection: 'investing' })
  rows.push({ label: '  OB Other LT Assets Settled',          key: 'cf_ob_other_lt_settled',    cfSection: 'investing' })
  rows.push({ label: '  OB ROU Assets Settled',               key: 'cf_ob_rou_settled',         cfSection: 'investing' })
  rows.push({ label: 'Net Investing Cash Flow',               key: 'cf_net_investing',           isTotal: true })
  rows.push({ spacer: true })

  // ── FINANCING ACTIVITIES ─────────────────────────────────────────────
  rows.push({ cfSectionHeader: true, cfSectionKey: 'financing', label: 'Financing Activities' })
  rows.push({ label: '  FA Bank Loan Drawdown',      key: 'cf_fa_loan_drawdown',   cfSection: 'financing' })
  rows.push({ label: '  FA Bank Loan Repayment',     key: 'cf_fa_loan_repayment',  isOutflow: true, cfSection: 'financing' })
  rows.push({ label: '  FA Bank Loan Interest Paid', key: 'cf_fa_loan_interest',   isOutflow: true, cfSection: 'financing' })
  rows.push({ label: '  Equity Injection (FA)',       key: 'cf_fa_equity_injection', cfSection: 'financing' })
  // Portfolio equity injections — one line per active stream (equity-funded share of disbursements)
  loanStreams.forEach(sk => {
    rows.push({ label: `  ${STREAM_LABELS[sk] ?? sk} Equity Injection`, key: `cf_equity_injection_${sk}`, cfSection: 'financing' })
  })
  rows.push({ label: '  Total Portfolio Equity Injection', key: 'cf_total_portfolio_equity_injection', cfSection: 'financing' })
  rows.push({ label: '  OB LT Bank Loan Principal Repaid', key: 'cf_ob_lt_bank_loan_paid',    isOutflow: true, cfSection: 'financing' })
  rows.push({ label: '  OB LT Bank Loan Interest Paid',    key: 'cf_ob_lt_bank_interest_paid', isOutflow: true, cfSection: 'financing' })
  rows.push({ label: '  OB Lease Rent Paid',               key: 'cf_ob_lease_rent_paid',       isOutflow: true, cfSection: 'financing' })
  rows.push({ label: '  OB Other LT Liabilities Paid',    key: 'cf_ob_other_lt_liab_paid', isOutflow: true, cfSection: 'financing' })
  rows.push({ label: '  OB Dividends Paid',               key: 'cf_ob_dividends_paid',     isOutflow: true, cfSection: 'financing' })
  rows.push({ label: '  Employee Profit Share Paid',              key: 'cf_employee_profit_share_paid',  isOutflow: true, cfSection: 'financing' })
  rows.push({ label: '  Shareholders First Dividend Paid',        key: 'cf_shareholders_first_div_paid', isOutflow: true, cfSection: 'financing' })
  rows.push({ label: '  Board of Directors Profit Share Paid',    key: 'cf_board_profit_share_paid',     isOutflow: true, cfSection: 'financing' })
  rows.push({ label: '  Shareholders Dividend Paid',              key: 'cf_shareholders_div_paid',       isOutflow: true, cfSection: 'financing' })
  // ── Sukuk Issuance CF ──────────────────────────────────────────────────
  rows.push({ label: '  Sukuk Issuance — Proceeds Received',      key: 'cf_sukuk_proceeds_received',  cfSection: 'financing' })
  rows.push({ label: '  Sukuk Issuance — Distribution Paid',      key: 'cf_sukuk_distribution_paid',  isOutflow: true, cfSection: 'financing' })
  rows.push({ label: '  Sukuk Issuance — Principal Repaid',       key: 'cf_sukuk_principal_repaid',   isOutflow: true, cfSection: 'financing' })
  rows.push({ label: '  Sukuk Issuance — Issuance Cost (Cash)',   key: 'cf_sukuk_issuance_cost_cash', isOutflow: true, cfSection: 'financing' })
  rows.push({ label: 'Net Financing Cash Flow',       key: 'cf_net_financing', isTotal: true })
  rows.push({ spacer: true })

  // ── Net Cash & Policy ────────────────────────────────────────────────
  rows.push({ label: 'Net Cash Before Minimum Cash Balance Policy', key: 'cf_net_change', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ cfSectionHeader: true, cfSectionKey: 'policy', label: 'Minimum Cash Balance Policy' })
  rows.push({ label: '  Minimum Cash Balance Required', key: 'cf_min_cash_balance', isPolicyBlock: true, cfSection: 'policy' })
  rows.push({ spacer: true, cfSection: 'policy' })
  rows.push({ label: '  Extra Cash Injections Required', key: null, isPolicyBlock: true, cfSection: 'policy' })  // header label only
  rows.push({
    label: '    Extra Equity Injection',
    key: 'cf_extra_equity_injection',
    isPolicyBlock: true,
    isIndented: true,
    isEditable: true,
    cfSection: 'policy',
  })
  rows.push({
    label: '    Extra ODA Withdrawal',
    key: 'cf_extra_oda_withdrawal',
    isPolicyBlock: true,
    isIndented: true,
    isLiveODA: true,
    cfSection: 'policy',
  })
  rows.push({ spacer: true, cfSection: 'policy' })

  rows.push({ label: 'Net Cash After Minimum Cash Balance Policy', key: 'cf_net_after_policy', isTotal: true, isLiveNet: true })
  rows.push({ spacer: true })
  rows.push({ label: 'Cumulative Cash Balance (Ending)', key: 'cf_cumulative_cash', isTotal: true, isLiveCum: true })

  return rows
})

// ── ODA Statement rows ───────────────────────────────────────────────────────
const odaStatementRows = [
  { label: 'ODAs Beginning Balance',  key: 'oda_beginning_balance' },
  { label: 'ODAs Withdrawals',        key: 'oda_withdrawals' },
  { label: 'ODAs Settlements',        key: 'oda_settlements', isOutflow: true },
  { label: 'ODAs Total Dues',         key: 'oda_total_dues',  isTotal: true },
  { spacer: true },
  { label: 'ODAs Interest Expenses',  key: 'oda_interest_expense' },
  { spacer: true },
  { label: 'Extra ODA Withdrawal',    key: 'oda_extra_withdrawal' },
  { spacer: true },
  { label: 'ODAs End Balance',        key: 'oda_end_balance', isTotal: true },
]
</script>