<template>
  <Head :title="`Actual vs Budget — ${study.name}`" />
  <AuthenticatedLayout>

    <StudyNav
      :company-id="company.id"
      :study-id="study.id"
      current-page="results"
      :streams="revenueStreams"
      :statuses="sectionStatuses"
    />

    <div class="min-h-screen" style="background:#0b1120; color:#e2e8f0;">

      <!-- ── HEADER ── -->
      <div style="background:#0f172a; border-bottom:1px solid #0E1E34;">
        <div class="max-w-full mx-auto px-6 py-5">
          <a :href="`/companies/${company.id}/financial-studies/${study.id}/results`"
            style="display:inline-flex;align-items:center;gap:6px;font-size:13px;color:#64748b;text-decoration:none;margin-bottom:12px;"
            onmouseover="this.style.color='#e2e8f0'" onmouseout="this.style.color='#64748b'">
            ← Back to Financial Results
          </a>
          <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:16px;">
            <div>
              <h1 style="font-size:22px;font-weight:700;color:#fff;">📊 Actual vs Budget</h1>
              <p style="color:#64748b;font-size:13px;margin-top:4px;">
                {{ company.name }} · {{ study.name }} — variance analysis
              </p>
            </div>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">

              <!-- Granularity toggle -->
              <div style="display:flex;background:#0E1E34;border:1px solid #334155;border-radius:8px;overflow:hidden;">
                <button v-for="g in ['Monthly','Annual']" :key="g" @click="granularity = g"
                  :style="`padding:7px 16px;font-size:12px;font-weight:600;border:none;cursor:pointer;transition:all .15s;
                    background:${granularity===g?'#0e7490':'transparent'};color:${granularity===g?'#fff':'#94a3b8'};`">
                  {{ g }}
                </button>
              </div>

              <a :href="`/companies/${company.id}/financial-studies/${study.id}/actuals`"
                style="display:flex;align-items:center;gap:6px;background:#7c3aed;color:#fff;border-radius:8px;padding:8px 16px;font-size:13px;font-weight:600;text-decoration:none;">
                ✏️ Edit Actuals
              </a>
            </div>
          </div>
        </div>
      </div>

      <div class="max-w-full px-6 py-6">

        <!-- ── HOW-TO HINT ── -->
        <div style="background:#1e1b4b;border:1px solid #4338ca;border-radius:10px;padding:14px 18px;margin-bottom:20px;display:flex;align-items:flex-start;gap:12px;">
          <span style="font-size:20px;">📝</span>
          <p style="font-size:12px;color:#818cf8;margin:0;line-height:1.6;">
            Click <strong style="color:#fbbf24;">✎</strong> in any Var% cell to add a variance note and action. 
            A <strong style="color:#60a5fa;">📝</strong> icon means a note already exists — click to edit it.
            Go to <strong style="color:#a78bfa;">✏️ Edit Actuals</strong> to add or update actual figures.
          </p>
        </div>

        <!-- ── STATEMENT TABS ── -->
        <div style="display:flex;gap:4px;margin-bottom:20px;border-bottom:2px solid #0E1E34;">
          <button v-for="tab in statementTabs" :key="tab.key" @click="activeStatement = tab.key"
            :style="`padding:12px 26px;font-size:15px;font-weight:600;border:none;cursor:pointer;
              border-bottom:2px solid ${activeStatement===tab.key?'#22d3ee':'transparent'};
              background:transparent;color:${activeStatement===tab.key?'#22d3ee':'#94a3b8'};transition:all .15s;`">
            {{ tab.label }}
          </button>
        </div>

        <!-- ══ INCOME STATEMENT ══ -->
        <div v-show="activeStatement==='income'"
          style="background:#0f172a;border:1px solid #1e3a5f;border-radius:12px;overflow:hidden;">
          <div style="padding:16px 20px;border-bottom:1px solid #1e3a5f;display:flex;align-items:center;justify-content:space-between;">
            <div>
              <p style="font-size:16px;font-weight:700;color:#f1f5f9;">Income Statement — Actual vs Budget</p>
              <p style="font-size:13px;color:#67e8f9;margin-top:3px;">{{ granularity }} view · {{ study.study_currency }}</p>
            </div>
            <div style="display:flex;align-items:center;gap:12px;">
              <span style="font-size:13px;color:#38bdf8;background:#0c1e35;border:1px solid #1e3a5f;padding:4px 12px;border-radius:6px;font-weight:600;">Budget</span>
              <span style="font-size:13px;color:#c4b5fd;background:#0c1e35;border:1px solid #1e3a5f;padding:4px 12px;border-radius:6px;font-weight:600;">Actual</span>
              <span style="font-size:13px;color:#fbbf24;background:#0c1e35;border:1px solid #1e3a5f;padding:4px 12px;border-radius:6px;font-weight:600;">Var %</span>
            </div>
          </div>
          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;" :style="granularity==='Monthly'?'min-width:2400px':''">
              <thead>
                <tr style="background:#162032;">
                  <th style="text-align:left;font-size:13px;font-weight:700;color:#e2e8f0;padding:12px 20px;position:sticky;left:0;background:#162032;z-index:10;width:280px;min-width:280px;border-bottom:2px solid #22d3ee;">
                    Line Item
                  </th>
                  <template v-for="col in displayColumns" :key="col.key">
                    <th style="text-align:right;font-size:13px;font-weight:700;color:#38bdf8;padding:10px 8px;white-space:nowrap;min-width:90px;border-bottom:2px solid #22d3ee;">
                      {{ col.label }}
                    </th>
                    <th style="text-align:right;font-size:13px;font-weight:700;color:#c4b5fd;padding:10px 8px;white-space:nowrap;min-width:90px;border-bottom:2px solid #22d3ee;">
                      Actual
                    </th>
                    <th style="text-align:right;font-size:13px;font-weight:700;color:#fbbf24;padding:10px 8px;white-space:nowrap;min-width:80px;border-bottom:2px solid #22d3ee;">
                      Var%
                    </th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in incomeStatementRows" :key="ri">
                  <tr v-if="row.spacer" style="height:6px;"><td :colspan="1+displayColumns.length*3"></td></tr>
                  <tr v-else-if="row.section" style="background:#1a2e45;">
                    <td style="padding:9px 20px;font-size:12px;font-weight:800;color:#22d3ee;text-transform:uppercase;letter-spacing:.08em;position:sticky;left:0;background:#1a2e45;z-index:5;">
                      {{ row.section }}
                    </td>
                    <td v-for="col in displayColumns" :key="col.key" colspan="3" style="padding:8px;background:#1a2e45;"></td>
                  </tr>
                  <tr v-else style="border-bottom:1px solid #0E1E34;"
                    :style="row.isTotal?'background:#0d1e32;font-weight:700;':''">
                    <td style="padding:10px 20px;font-size:14px;position:sticky;left:0;z-index:5;"
                      :style="`background:${row.isTotal?'#0d1e32':'#0f172a'};color:${row.isTotal?'#f1f5f9':'#e2e8f0'};font-weight:${row.isTotal?700:400};`">
                      {{ row.label }}
                    </td>
                    <template v-for="col in displayColumns" :key="col.key+'avb'">
                      <!-- Budget -->
                      <td style="text-align:right;padding:10px 8px;font-family:monospace;font-size:14px;color:#38bdf8;white-space:nowrap;">
                        {{ fmtCell(getVal(col.key, row.key)) }}
                      </td>
                      <!-- Actual -->
                      <td style="text-align:right;padding:10px 8px;font-family:monospace;font-size:14px;color:#c4b5fd;white-space:nowrap;">
                        {{ fmtActual(col.key, row.key) }}
                      </td>
                      <!-- Var% + note button -->
                      <td style="text-align:right;padding:10px 8px;font-family:monospace;font-size:14px;white-space:nowrap;">
                        <div style="display:inline-flex;align-items:center;gap:4px;justify-content:flex-end;">
                          <span style="font-weight:600;" :style="`color:${varPctColor(col.key, row.key)};`">
                            {{ fmtVariance(col.key, row.key) }}
                          </span>
                          <button v-if="getActual(col.key, row.key) !== null"
                            @click.stop="openNoteModal(col.key, row.key, row.label)"
                            :style="`background:${hasNote(col.key,row.key)?'#1e3a5f':'transparent'};
                              border:1px solid ${hasNote(col.key,row.key)?'#22d3ee':'#334155'};
                              border-radius:4px;padding:2px 6px;cursor:pointer;font-size:12px;
                              color:${hasNote(col.key,row.key)?'#67e8f9':'#64748b'};line-height:1.4;`">
                            {{ hasNote(col.key,row.key) ? '📝' : '✎' }}
                          </button>
                        </div>
                      </td>
                    </template>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══ BALANCE SHEET ══ -->
        <div v-show="activeStatement==='balance'"
          style="background:#0f172a;border:1px solid #1e3a5f;border-radius:12px;overflow:hidden;">
          <div style="padding:16px 20px;border-bottom:1px solid #1e3a5f;">
            <p style="font-size:16px;font-weight:700;color:#f1f5f9;">Balance Sheet — Actual vs Budget</p>
            <p style="font-size:13px;color:#67e8f9;margin-top:3px;">End-of-month positions in {{ study.study_currency }}</p>
          </div>
          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;" :style="granularity==='Monthly'?'min-width:2400px':''">
              <thead>
                <tr style="background:#162032;">
                  <th style="text-align:left;font-size:13px;font-weight:700;color:#e2e8f0;padding:12px 20px;position:sticky;left:0;background:#162032;z-index:10;width:280px;min-width:280px;border-bottom:2px solid #22d3ee;">Line Item</th>
                  <template v-for="col in displayColumns" :key="col.key">
                    <th style="text-align:right;font-size:13px;font-weight:700;color:#38bdf8;padding:10px 8px;white-space:nowrap;min-width:90px;border-bottom:2px solid #22d3ee;">{{ col.label }}</th>
                    <th style="text-align:right;font-size:13px;font-weight:700;color:#c4b5fd;padding:10px 8px;white-space:nowrap;min-width:90px;border-bottom:2px solid #22d3ee;">Actual</th>
                    <th style="text-align:right;font-size:13px;font-weight:700;color:#fbbf24;padding:10px 8px;white-space:nowrap;min-width:80px;border-bottom:2px solid #22d3ee;">Var%</th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in balanceSheetRows" :key="ri">
                  <tr v-if="row.spacer" style="height:6px;"><td :colspan="1+displayColumns.length*3"></td></tr>
                  <tr v-else-if="row.section" style="background:#1a2e45;">
                    <td style="padding:9px 20px;font-size:12px;font-weight:800;color:#22d3ee;text-transform:uppercase;letter-spacing:.08em;position:sticky;left:0;background:#1a2e45;z-index:5;">
                      {{ row.section }}
                    </td>
                    <td v-for="col in displayColumns" :key="col.key" colspan="3" style="padding:8px;background:#1a2e45;"></td>
                  </tr>
                  <tr v-else style="border-bottom:1px solid #0E1E34;" :style="row.isTotal?'font-weight:700;background:#0d1e32;':''">
                    <td style="padding:10px 20px;font-size:14px;position:sticky;left:0;z-index:5;"
                      :style="`background:${row.isTotal?'#0d1e32':'#0f172a'};color:${row.isTotal?'#f1f5f9':'#e2e8f0'};font-weight:${row.isTotal?700:400};`">
                      {{ row.label }}
                    </td>
                    <template v-for="col in displayColumns" :key="col.key+'avb'">
                      <td style="text-align:right;padding:10px 8px;font-family:monospace;font-size:14px;color:#38bdf8;white-space:nowrap;">
                        {{ fmtCell(getVal(col.key, row.key)) }}
                      </td>
                      <td style="text-align:right;padding:10px 8px;font-family:monospace;font-size:14px;color:#c4b5fd;white-space:nowrap;">
                        {{ fmtActual(col.key, row.key) }}
                      </td>
                      <td style="text-align:right;padding:10px 8px;font-family:monospace;font-size:14px;white-space:nowrap;">
                        <div style="display:inline-flex;align-items:center;gap:4px;justify-content:flex-end;">
                          <span style="font-weight:600;" :style="`color:${varPctColor(col.key,row.key)};`">{{ fmtVariance(col.key,row.key) }}</span>
                          <button v-if="getActual(col.key,row.key) !== null"
                            @click.stop="openNoteModal(col.key,row.key,row.label)"
                            :style="`background:${hasNote(col.key,row.key)?'#1e3a5f':'transparent'};
                              border:1px solid ${hasNote(col.key,row.key)?'#22d3ee':'#334155'};
                              border-radius:4px;padding:2px 6px;cursor:pointer;font-size:12px;
                              color:${hasNote(col.key,row.key)?'#67e8f9':'#64748b'};line-height:1.4;`">
                            {{ hasNote(col.key,row.key) ? '📝' : '✎' }}
                          </button>
                        </div>
                      </td>
                    </template>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>

        <!-- ══ CASH FLOW ══ -->
        <div v-show="activeStatement==='cashflow'"
          style="background:#0f172a;border:1px solid #1e3a5f;border-radius:12px;overflow:hidden;margin-top:0;">
          <div style="padding:16px 20px;border-bottom:1px solid #1e3a5f;display:flex;align-items:center;justify-content:space-between;">
            <div>
              <p style="font-size:16px;font-weight:700;color:#f1f5f9;">Cash Flow Statement — Actual vs Budget</p>
              <p style="font-size:13px;color:#67e8f9;margin-top:3px;">{{ granularity }} view · {{ study.study_currency }}</p>
            </div>
            <div style="display:flex;align-items:center;gap:12px;">
              <span style="font-size:13px;color:#38bdf8;background:#0c1e35;border:1px solid #1e3a5f;padding:4px 12px;border-radius:6px;font-weight:600;">Budget</span>
              <span style="font-size:13px;color:#c4b5fd;background:#0c1e35;border:1px solid #1e3a5f;padding:4px 12px;border-radius:6px;font-weight:600;">Actual</span>
              <span style="font-size:13px;color:#fbbf24;background:#0c1e35;border:1px solid #1e3a5f;padding:4px 12px;border-radius:6px;font-weight:600;">Var %</span>
            </div>
          </div>
          <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;" :style="granularity==='Monthly'?'min-width:2400px':''">
              <thead>
                <tr style="background:#162032;">
                  <th style="text-align:left;font-size:13px;font-weight:700;color:#e2e8f0;padding:12px 20px;position:sticky;left:0;background:#162032;z-index:10;width:280px;min-width:280px;border-bottom:2px solid #22d3ee;">Line Item</th>
                  <template v-for="col in displayColumns" :key="col.key">
                    <th style="text-align:right;font-size:13px;font-weight:700;color:#38bdf8;padding:10px 8px;white-space:nowrap;min-width:90px;border-bottom:2px solid #22d3ee;">{{ col.label }}</th>
                    <th style="text-align:right;font-size:13px;font-weight:700;color:#c4b5fd;padding:10px 8px;white-space:nowrap;min-width:90px;border-bottom:2px solid #22d3ee;">Actual</th>
                    <th style="text-align:right;font-size:13px;font-weight:700;color:#fbbf24;padding:10px 8px;white-space:nowrap;min-width:80px;border-bottom:2px solid #22d3ee;">Var%</th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, ri) in cashFlowRows" :key="ri">
                  <tr v-if="row.spacer" style="height:6px;"><td :colspan="1+displayColumns.length*3"></td></tr>
                  <tr v-else-if="row.section" style="background:#1a2e45;">
                    <td style="padding:9px 20px;font-size:12px;font-weight:800;color:#22d3ee;text-transform:uppercase;letter-spacing:.08em;position:sticky;left:0;background:#1a2e45;z-index:5;">
                      {{ row.section }}
                    </td>
                    <td v-for="col in displayColumns" :key="col.key" colspan="3" style="padding:8px;background:#1a2e45;"></td>
                  </tr>
                  <tr v-else style="border-bottom:1px solid #0E1E34;" :style="row.isTotal?'font-weight:700;background:#0d1e32;':''">
                    <td style="padding:10px 20px;font-size:14px;position:sticky;left:0;z-index:5;"
                      :style="`background:${row.isTotal?'#0d1e32':'#0f172a'};color:${row.isTotal?'#f1f5f9':'#e2e8f0'};font-weight:${row.isTotal?700:400};`">
                      {{ row.label }}
                    </td>
                    <template v-for="col in displayColumns" :key="col.key+'cf'">
                      <td style="text-align:right;padding:10px 8px;font-family:monospace;font-size:14px;color:#38bdf8;white-space:nowrap;">
                        {{ fmtCell(getVal(col.key, row.key)) }}
                      </td>
                      <td style="text-align:right;padding:10px 8px;font-family:monospace;font-size:14px;color:#c4b5fd;white-space:nowrap;">
                        {{ fmtActual(col.key, row.key) }}
                      </td>
                      <td style="text-align:right;padding:10px 8px;font-family:monospace;font-size:14px;white-space:nowrap;">
                        <div style="display:inline-flex;align-items:center;gap:4px;justify-content:flex-end;">
                          <span style="font-weight:600;" :style="`color:${varPctColor(col.key,row.key)};`">{{ fmtVariance(col.key,row.key) }}</span>
                          <button v-if="getActual(col.key,row.key) !== null"
                            @click.stop="openNoteModal(col.key,row.key,row.label)"
                            :style="`background:${hasNote(col.key,row.key)?'#1e3a5f':'transparent'};
                              border:1px solid ${hasNote(col.key,row.key)?'#22d3ee':'#334155'};
                              border-radius:4px;padding:2px 6px;cursor:pointer;font-size:12px;
                              color:${hasNote(col.key,row.key)?'#67e8f9':'#64748b'};line-height:1.4;`">
                            {{ hasNote(col.key,row.key) ? '📝' : '✎' }}
                          </button>
                        </div>
                      </td>
                    </template>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>

      </div><!-- /px-6 -->
    </div>

    <!-- ══ VARIANCE NOTE MODAL ══ -->
    <teleport to="body">
      <div v-if="noteModalOpen"
        style="position:fixed;inset:0;background:rgba(0,0,0,.65);z-index:10000;display:flex;align-items:center;justify-content:center;padding:16px;">
        <div style="background:#131c2e;border:1px solid #0E1E34;border-radius:14px;width:480px;max-width:96vw;overflow:hidden;box-shadow:0 25px 60px rgba(0,0,0,.6);">

          <!-- Header -->
          <div style="padding:18px 22px 14px;display:flex;align-items:flex-start;justify-content:space-between;border-bottom:1px solid #0E1E34;">
            <div>
              <p style="font-size:16px;font-weight:700;color:#fff;margin:0;">Variance Note</p>
              <p style="font-size:12px;color:#64748b;margin:3px 0 0;">{{ company.name }} · {{ formatMonth(noteModal.month) }}</p>
              <p style="font-size:12px;color:#94a3b8;margin:4px 0 0;">{{ noteModal.lineLabel }}</p>
              <p style="font-size:12px;margin:6px 0 0;display:flex;gap:14px;">
                <span>Budget: <strong style="color:#3b82f6;">{{ fmtNum(noteModal.budget) }}</strong></span>
                <span>Actual: <strong style="color:#a78bfa;">{{ fmtNum(noteModal.actual) }}</strong></span>
                <span>Var: <strong :style="`color:${noteModal.variance>=0?'#22c55e':'#ef4444'};`">
                  {{ noteModal.variance >= 0 ? '+' : '' }}{{ fmtNum(noteModal.variance) }}
                </strong></span>
              </p>
            </div>
            <button @click="noteModalOpen=false"
              style="background:transparent;border:none;color:#64748b;font-size:18px;cursor:pointer;padding:2px 6px;">✕</button>
          </div>

          <!-- Body -->
          <div style="padding:20px 22px;">
            <div style="margin-bottom:18px;">
              <label style="display:block;font-size:11px;font-weight:700;color:#3b82f6;text-transform:uppercase;letter-spacing:.07em;margin-bottom:8px;">💬 Variance Comment</label>
              <textarea v-model="noteForm.variance_comment" rows="3"
                placeholder="Explain the reason for this variance..."
                style="width:100%;background:#0f172a;border:1px solid #334155;color:#e2e8f0;padding:10px 12px;border-radius:8px;font-size:13px;outline:none;resize:vertical;box-sizing:border-box;font-family:inherit;"
                @focus="$event.target.style.borderColor='#3b82f6'"
                @blur="$event.target.style.borderColor='#334155'"></textarea>
            </div>
            <div style="margin-bottom:20px;">
              <label style="display:block;font-size:11px;font-weight:700;color:#f59e0b;text-transform:uppercase;letter-spacing:.07em;margin-bottom:8px;">⚡ Action To Be Taken</label>
              <textarea v-model="noteForm.action_to_take" rows="3"
                placeholder="Describe the corrective action or next step..."
                style="width:100%;background:#0f172a;border:1px solid #92400e;color:#e2e8f0;padding:10px 12px;border-radius:8px;font-size:13px;outline:none;resize:vertical;box-sizing:border-box;font-family:inherit;"
                @focus="$event.target.style.borderColor='#f59e0b'"
                @blur="$event.target.style.borderColor='#92400e'"></textarea>
            </div>
            <div style="margin-bottom:22px;">
              <label style="display:block;font-size:12px;font-weight:600;color:#94a3b8;text-transform:uppercase;letter-spacing:.05em;margin-bottom:10px;">Priority</label>
              <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;">
                <button v-for="p in [{k:'low',label:'Low',ac:'#475569',bg:'#0E1E34'},{k:'medium',label:'Medium',ac:'#d97706',bg:'#78350f'},{k:'high',label:'High',ac:'#dc2626',bg:'#450a0a'}]"
                  :key="p.k" @click="noteForm.priority=p.k"
                  :style="`padding:9px;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer;transition:all .15s;
                    border:1px solid ${noteForm.priority===p.k?p.ac:'#0E1E34'};
                    background:${noteForm.priority===p.k?p.bg:'transparent'};
                    color:${noteForm.priority===p.k?'#fff':'#64748b'};`">
                  {{ p.label }}
                </button>
              </div>
            </div>
          </div>

          <!-- Footer -->
          <div style="padding:14px 22px 18px;display:grid;grid-template-columns:1fr 1fr;gap:10px;border-top:1px solid #0E1E34;">
            <button @click="noteModalOpen=false"
              style="padding:10px;background:#0E1E34;border:1px solid #334155;color:#94a3b8;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer;">
              Cancel
            </button>
            <button @click="saveVarianceNote" :disabled="savingNote"
              style="padding:10px;background:#1d4ed8;border:none;color:#fff;border-radius:8px;font-size:14px;font-weight:700;cursor:pointer;">
              {{ savingNote ? 'Saving…' : 'Save Note' }}
            </button>
          </div>
          <p v-if="noteSaved" style="text-align:center;font-size:12px;color:#22c55e;padding:0 22px 14px;">✓ Note saved</p>
        </div>
      </div>
    </teleport>

  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import StudyNav from '@/Components/Study/StudyNav.vue'

const props = defineProps({
  company:           { type: Object, required: true },
  study:             { type: Object, required: true },
  revenueStreams:    { type: Array,  default: () => [] },
  sectionStatuses:   { type: Object, default: () => ({}) },
  studyMonths:       { type: Array,  default: () => [] },
  monthly:           { type: Object, default: () => ({}) },
  actuals:           { type: Object, default: () => ({}) },
  varianceNotes:     { type: Object, default: () => ({}) },
  expenseLines:      { type: Array,  default: () => [] },
  manpowerDeptLines: { type: Array,  default: () => [] },
})

// ── State ───────────────────────────────────────────────────────────────────
const granularity     = ref('Monthly')
const activeStatement = ref('income')

const localActuals = ref(JSON.parse(JSON.stringify(props.actuals ?? {})))
const localNotes   = ref(JSON.parse(JSON.stringify(props.varianceNotes ?? {})))

const noteModalOpen = ref(false)
const noteModal     = ref({ month: '', lineKey: '', lineLabel: '', budget: 0, actual: 0, variance: 0 })
const noteForm      = ref({ variance_comment: '', action_to_take: '', priority: 'medium' })
const savingNote    = ref(false)
const noteSaved     = ref(false)

const statementTabs = [
  { key: 'income',   label: '📊 Income Statement' },
  { key: 'balance',  label: '🏦 Balance Sheet' },
  { key: 'cashflow', label: '💸 Cash Flow' },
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

// ── Value lookups ────────────────────────────────────────────────────────────
function getVal(colKey, rowKey) {
  if (!rowKey) return 0
  if (colKey.startsWith('year_')) {
    const year = colKey.substring(5)
    if (rowKey.startsWith('bs_')) {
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

function getActual(colKey, rowKey) {
  if (!rowKey) return null
  if (colKey.startsWith('year_')) {
    const year = colKey.substring(5)
    // Balance sheet rows are stocks: the yearly actual is the year-END figure (same as the budget),
    // never the months added together.
    if (rowKey.startsWith('bs_')) {
      const lastYm = props.studyMonths.filter(ym => ym.startsWith(year)).at(-1)
      const last   = lastYm ? localActuals.value[lastYm]?.[rowKey]?.value : undefined
      return last !== undefined ? last : null
    }
    let sum = 0; let hasAny = false
    for (const ym of props.studyMonths) {
      if (ym.startsWith(year)) {
        const v = localActuals.value[ym]?.[rowKey]?.value
        if (v !== undefined) { sum += v; hasAny = true }
      }
    }
    return hasAny ? sum : null
  }
  const v = localActuals.value[colKey]?.[rowKey]?.value
  return v !== undefined ? v : null
}

function variancePct(colKey, rowKey) {
  const budget = getVal(colKey, rowKey)
  const actual = getActual(colKey, rowKey)
  if (actual === null || budget === 0) return null
  return ((actual - budget) / Math.abs(budget)) * 100
}

function fmtActual(colKey, rowKey) {
  const v = getActual(colKey, rowKey)
  return v === null ? '—' : fmtCell(v)
}

function fmtVariance(colKey, rowKey) {
  const pct = variancePct(colKey, rowKey)
  if (pct === null) return '—'
  return (pct >= 0 ? '+' : '') + pct.toFixed(1) + '%'
}

function varPctColor(colKey, rowKey) {
  const pct = variancePct(colKey, rowKey)
  if (pct === null) return '#475569'
  return pct >= 0 ? '#22c55e' : '#ef4444'
}

// ── Formatting ───────────────────────────────────────────────────────────────
function fmtNum(v) {
  if (v === null || v === undefined) return '0'
  return Math.round(v).toLocaleString('en-US')
}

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
  return (months[parseInt(m)-1] ?? m) + ' ' + y
}

// ── Note helpers ─────────────────────────────────────────────────────────────
function hasNote(colKey, rowKey) {
  return !!(localNotes.value[colKey]?.[rowKey])
}

function openNoteModal(colKey, rowKey, rowLabel) {
  const budget   = getVal(colKey, rowKey)
  const actual   = getActual(colKey, rowKey) ?? 0
  const existing = localNotes.value[colKey]?.[rowKey]
  noteModal.value = { month: colKey, lineKey: rowKey, lineLabel: rowLabel, budget, actual, variance: actual - budget }
  noteForm.value  = {
    variance_comment: existing?.variance_comment ?? '',
    action_to_take:   existing?.action_to_take   ?? '',
    priority:         existing?.priority          ?? 'medium',
  }
  noteSaved.value     = false
  noteModalOpen.value = true
}


async function saveVarianceNote() {
  savingNote.value = true
  noteSaved.value  = false
  const payload = {
    month:            noteModal.value.month,
    line_key:         noteModal.value.lineKey,
    variance_comment: noteForm.value.variance_comment,
    action_to_take:   noteForm.value.action_to_take,
    priority:         noteForm.value.priority,
  }
  // Optimistic local update
  if (!localNotes.value[payload.month]) localNotes.value[payload.month] = {}
  localNotes.value[payload.month][payload.line_key] = {
    variance_comment: payload.variance_comment,
    action_to_take:   payload.action_to_take,
    priority:         payload.priority,
  }
  try {
    await window.axios.post(
      `/companies/${props.company.id}/financial-studies/${props.study.id}/results/variance-notes`,
      payload
    )
    noteSaved.value = true
  } finally {
    savingNote.value = false
  }
}

// ── Stream / helper constants ─────────────────────────────────────────────────
const STREAM_LABELS = {
  leasing: 'Leasing', ijara_mortgage: 'Ijara Mortgage',
  direct_factoring: 'Direct Factoring', reverse_factoring: 'Reverse Factoring',
  portfolio_mortgage: 'Portfolio Mortgage', micro_finance: 'Microfinance',
  consumer_finance: 'Consumer Finance', sukuk: 'Sukuk',
}
const BS_STREAM_LABELS = { ...STREAM_LABELS }

const activeStreams = computed(() => (props.revenueStreams ?? []).filter(s => s !== 'securitization'))

function ccKey(cc) {
  return (cc ?? '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '')
}

// ── Income Statement rows ─────────────────────────────────────────────────────
const incomeStatementRows = computed(() => {
  const streams   = activeStreams.value
  const hasSec    = (props.revenueStreams ?? []).includes('securitization')
  const odaStreams = streams.filter(s => ['direct_factoring','micro_finance','consumer_finance','sukuk'].includes(s))
  const rows = []

  rows.push({ section: 'Revenue' })
  // Interest income group header + per-stream
  rows.push({ label: 'Interest / Discount Income', key: 'accrued_revenue', isTotal: true })
  for (const sk of streams) rows.push({ label: `  · ${STREAM_LABELS[sk]??sk}`, key: `${sk}_accrued_revenue` })
  rows.push({ spacer: true })
  rows.push({ label: '  OB Portfolio Interest Income',         key: 'ob_portfolio_interest_income' })
  rows.push({ label: '  OB Corridor Change Gain / (Loss)',     key: 'ob_corridor_change_gain_loss' })

  // Admin fee group header + per-stream
  rows.push({ label: 'Administration Fee Income', key: 'admin_fee_income', isTotal: true })
  for (const sk of streams) rows.push({ label: `  · ${STREAM_LABELS[sk]??sk}`, key: `${sk}_admin_fee_income` })
  rows.push({ spacer: true })

  if ((props.revenueStreams ?? []).includes('micro_finance')) {
    rows.push({ label: '  Microfinance Setup Fees', key: 'micro_finance_setup_fee_income' })
  }
  rows.push({ label: '  Collection Revenue',           key: 'collection_revenue' })
  if (hasSec) {
    rows.push({ label: '  Securitization Gain / (Loss)', key: 'securitization_profit_loss' })
  }
  rows.push({ label: 'Total Revenue', key: 'total_revenue', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ section: 'Cost of Service' })
  rows.push({ label: 'Bank MTL Funding Cost', key: 'bank_funding_cost', isTotal: true })
  for (const sk of streams) rows.push({ label: `  · ${STREAM_LABELS[sk]??sk}`, key: `${sk}_bank_funding_cost` })
  rows.push({ spacer: true })
  rows.push({ label: '  OB Portfolio Loan Interest', key: 'ob_portfolio_loan_interest' })

  // as the results page (round 3): the total whenever a stream draws on the ODA, a line for direct factoring and
  // microfinance only (consumer finance and sukuk draw on the study's ODA, whose interest is the total)
  if (odaStreams.length > 0) {
    rows.push({ label: 'ODA Funding Cost', key: 'oda_funding_cost', isTotal: true })
    for (const sk of odaStreams.filter(s => ['direct_factoring','micro_finance'].includes(s))) rows.push({ label: `  · ${STREAM_LABELS[sk]??sk}`, key: `${sk}_oda_funding_cost` })
    rows.push({ spacer: true })
  }

  if (hasSec) {
    rows.push({ label: '  Securitization Expense',    key: 'securitization_expense' })
    rows.push({ label: '  MTL Early Settlement Exp.', key: 'settlement_expense' })
  }
  if (streams.includes('sukuk')) {
    rows.push({ label: '  Sukuk Custody Fee', key: 'sukuk_custody_fee' })   // round 3, as the results page
  }

  // Cost-of-service manpower dept lines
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

  // the ECL after EBITDA, with the depreciation and amortisation (phase 8, as Vero)
  rows.push({ section: 'ECL, Depreciation & Amortisation' })
  rows.push({ label: 'ECL Provision', key: 'ecl_provision', isTotal: true })
  for (const sk of streams) rows.push({ label: `  · ${STREAM_LABELS[sk]??sk}`, key: `${sk}_ecl_provision` })
  rows.push({ label: '  Opening Balance FA Dep.', key: 'dep_existing_fa' })
  rows.push({ label: '  New Assets Dep.',          key: 'dep_new_fa' })
  rows.push({ label: '  Total Depreciation',       key: 'total_depreciation' })
  rows.push({ label: '  Opening Balance — ROU Amortisation', key: 'ob_rou_amortisation' })
  rows.push({ label: 'EBIT', key: 'ebit', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ section: 'Other Items' })
  rows.push({ label: '  Surplus Cash Interest Income',           key: 'surplus_cash_interest_income' })
  rows.push({ label: '  OB Dividend from Investment',            key: 'ob_lt_invest_dividends' })
  rows.push({ label: '  FA Bank Loan Interest',                  key: 'fa_loan_interest_expense' })
  rows.push({ label: '  OB Lease / ROU Interest',               key: 'ob_lease_rent_interest' })
  rows.push({ label: '  Sukuk Issuance Financing Cost',          key: 'sukuk_issuance_net_financing_cost' })
  rows.push({ label: 'EBT (Pre-Tax Profit)', key: 'ebt', isTotal: true })
  rows.push({ spacer: true })
  rows.push({ label: '  Income Tax', key: 'income_tax' })
  rows.push({ label: 'NET PROFIT',   key: 'net_profit', isTotal: true })

  return rows
})

// ── Balance Sheet rows ────────────────────────────────────────────────────────
const balanceSheetRows = computed(() => {
  const streams = activeStreams.value
  const rows = []

  rows.push({ section: 'Non-Current Assets' })
  rows.push({ label: '  Gross Fixed Assets',        key: 'bs_gross_fa' })
  rows.push({ label: '  Accumulated Depreciation',  key: 'bs_accum_dep' })
  rows.push({ label: '  Net Fixed Assets',          key: 'bs_net_fa',          isTotal: true })
  rows.push({ label: '  Long-Term Investments',     key: 'bs_lt_investments' })
  rows.push({ label: '  Other Long-Term Assets',    key: 'bs_other_lt_assets' })
  rows.push({ label: '  Right-of-Use Assets',       key: 'bs_rou_assets' })
  rows.push({ spacer: true })

  rows.push({ section: 'Loan Portfolio' })
  rows.push({ label: '  Outstanding Portfolio',     key: 'bs_portfolio' })
  rows.push({ label: '    ↳ OB Portfolio',          key: 'bs_ob_portfolio' })
  for (const sk of streams) {
    if (BS_STREAM_LABELS[sk]) rows.push({ label: `    ↳ ${BS_STREAM_LABELS[sk]}`, key: `bs_portfolio_${sk}` })
  }
  rows.push({ label: '  (ECL Reserve)',             key: 'bs_ecl_reserve' })
  rows.push({ label: '  Accrued Revenue',           key: 'bs_accrued_revenue' })
  rows.push({ spacer: true })

  rows.push({ section: 'Current Assets' })
  rows.push({ label: '  Cash & Banks',              key: 'bs_cash' })
  rows.push({ label: '  Other Debtors',             key: 'bs_other_debtors' })
  rows.push({ spacer: true })
  rows.push({ label: 'TOTAL ASSETS',               key: 'bs_total_assets',      isTotal: true })
  rows.push({ spacer: true })

  rows.push({ section: 'Liabilities' })
  rows.push({ label: '  Portfolio Funding Loans',   key: 'bs_portfolio_loans' })
  rows.push({ label: '  ODA Facilities',            key: 'bs_oda' })
  rows.push({ label: '  Deferred Revenue (DF+PM)',  key: 'bs_deferred_revenue' })
  rows.push({ label: '  Sukuk Issuance Liability',  key: 'bs_sukuk_liability' })
  rows.push({ label: '  Accrued Sukuk Distribution',key: 'bs_accrued_sukuk_dist' })
  rows.push({ label: '  FA Bank Loan',              key: 'bs_fa_bank_loan' })
  rows.push({ label: '  FA Supplier Payable',       key: 'bs_fa_supplier_payable' })
  rows.push({ label: '  LT Bank Loans (Opening)',   key: 'bs_lt_bank_loans' })
  rows.push({ label: '  Lease Rent Liabilities',    key: 'bs_lease_rent_liabilities' })
  rows.push({ label: '  Other LT Liabilities',     key: 'bs_other_lt_liabilities' })
  rows.push({ label: '  Corporate Tax Payable',     key: 'bs_tax_payable' })
  rows.push({ label: '  Salary Tax Payable',        key: 'bs_salary_tax_payable' })
  rows.push({ label: '  Social Ins. Payable',       key: 'bs_social_ins_payable' })
  rows.push({ label: '  Employee Profit Share Payable',           key: 'bs_employee_profit_share_payable' })
  rows.push({ label: '  Shareholders First Dividend Payable',     key: 'bs_shareholders_first_div_payable' })
  rows.push({ label: '  Board of Directors Profit Share Payable', key: 'bs_board_profit_share_payable' })
  rows.push({ label: '  Shareholders Dividend Payable',           key: 'bs_shareholders_div_payable' })
  rows.push({ label: '  Accrued Bank Interest',     key: 'bs_accrued_expense' })
  rows.push({ label: '  Other Creditors',           key: 'bs_other_creditors' })
  rows.push({ label: 'Total Liabilities',           key: 'bs_total_liabilities', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ section: "Shareholders' Equity" })
  rows.push({ label: '  Paid-up Capital',           key: 'bs_paid_up_capital' })
  rows.push({ label: '  Extra Equity Injections',   key: 'bs_extra_equity_injections' })
  rows.push({ label: '  Legal Reserve',             key: 'bs_legal_reserve' })
  rows.push({ label: '  FRA Reserve',               key: 'bs_fra_reserve' })
  rows.push({ label: '  General Reserve',           key: 'bs_general_reserve' })
  rows.push({ label: '  Retained Earnings (B/F)',   key: 'bs_retained_earnings' })
  rows.push({ label: '  Net Profit (Period)',        key: 'bs_net_profit_period' })
  rows.push({ label: 'Total Equity',                key: 'bs_total_equity',      isTotal: true })
  rows.push({ spacer: true })
  rows.push({ label: 'TOTAL LIABILITIES & EQUITY',  key: 'bs_total_liab_equity', isTotal: true })

  return rows
})

// ── Cash Flow rows ────────────────────────────────────────────────────────────
const cashFlowRows = computed(() => {
  const loanStreams = (props.revenueStreams ?? []).filter(s => s !== 'securitization')
  const hasSec     = (props.revenueStreams ?? []).includes('securitization')
  const odaStreams  = loanStreams.filter(s => ['direct_factoring','micro_finance','consumer_finance','sukuk'].includes(s))
  const rows = []

  rows.push({ section: 'Operating Activities' })
  rows.push({ label: '  Surplus Cash Interest Income', key: 'cf_surplus_cash_interest' })

  for (const sk of loanStreams) {
    const label = sk === 'direct_factoring'
      ? '  Direct Factoring Collection (Face Value)'
      : sk === 'sukuk'
        ? '  Sukuk Distributions Received'   // round 3: the face value repaid is an investing cash flow
        : `  ${STREAM_LABELS[sk]??sk} Collection (Principal + Interest)`
    rows.push({ label, key: `cf_collection_${sk}` })
  }
  if (hasSec) {
    rows.push({ label: '  Securitization Collections', key: 'collection_revenue' })
  }
  rows.push({ label: '  ↳ Admin Fee Collections', key: 'cf_admin_fee_collection' })

  for (const sk of loanStreams.filter(s => s !== 'sukuk')) {   // the sukuk bought is investing (round 3)
    const label = sk === 'direct_factoring'
      ? '  Direct Factoring Disbursement (Net)'
      : `  ${STREAM_LABELS[sk]??sk} Disbursements`
    rows.push({ label, key: `cf_disbursement_${sk}` })
  }
  for (const sk of loanStreams) {
    rows.push({ label: `  ${STREAM_LABELS[sk]??sk} Bank Loan Received`, key: `cf_bank_received_${sk}` })
  }
  for (const sk of odaStreams) {
    rows.push({ label: `  ${STREAM_LABELS[sk]??sk} ODA Received`, key: `cf_oda_received_${sk}` })
  }

  if (hasSec) {
    rows.push({ label: '  Securitization NPV Proceeds',          key: 'cf_securitization_npv' })
    rows.push({ label: '  MTL Early Settlement Payment',         key: 'cf_securitization_mtl_principal' })
    rows.push({ label: '  MTL Early Settlement Expense Payment', key: 'cf_securitization_settlement' })
    rows.push({ label: '  Securitization Expense Paid',          key: 'cf_securitization_expense' })
  }
  if (loanStreams.includes('sukuk')) {
    rows.push({ label: '  Sukuk Custody Fee Paid', key: 'cf_sukuk_custody_fee_paid' })
  }

  rows.push({ label: '  Bank Funding Payment (Principal + Interest)', key: 'cf_bank_funding_payment' })
  rows.push({ label: '  ODA Withdrawal',  key: 'cf_extra_oda_withdrawal' })
  rows.push({ label: '  ODA Settlements', key: 'cf_oda_settlements' })
  rows.push({ label: '  Manpower — Net Salary Paid',        key: 'cf_manpower_paid' })
  rows.push({ label: '  Salary Tax Paid (Prior Month)',     key: 'cf_salary_tax_paid' })
  rows.push({ label: '  Social Insurance Paid (Prior Month)', key: 'cf_social_ins_paid' })

  for (const el of (props.expenseLines ?? [])) {
    rows.push({ label: '  ' + el.label + ' (paid)', key: el.cf_key })
  }

  rows.push({ label: '  Tax Paid',                               key: 'cf_tax_paid' })
  rows.push({ label: '  OB Other Debtors Collected',             key: 'cf_ob_other_deb_settled' })
  rows.push({ label: '  OB Other Creditors Paid',                key: 'cf_ob_other_cred_paid' })
  rows.push({ label: '  OB Portfolio Principal Collected',       key: 'cf_ob_portfolio_principal_collected' })
  rows.push({ label: '  OB Portfolio Interest Collected',        key: 'cf_ob_portfolio_interest_collected' })
  rows.push({ label: '  OB Corridor Change Gain / (Loss)',       key: 'cf_ob_corridor_change' })
  if ((props.revenueStreams ?? []).includes('micro_finance')) {
    rows.push({ label: '  Microfinance Setup Fees Collected', key: 'cf_micro_finance_setup_fee' })
  }
  rows.push({ label: 'Net Operating Cash Flow', key: 'cf_net_operating', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ section: 'Investing Activities' })
  rows.push({ label: '  CAPEX — FA Supplier Pmts',           key: 'cf_capex' })
  if (loanStreams.includes('sukuk')) {
    // round 3 (the user's decision): the sukuk bought and repaid are investing cash flows
    rows.push({ label: '  Sukuk Purchased',            key: 'cf_sukuk_purchase' })
    rows.push({ label: '  Sukuk Matured (Face Value)', key: 'cf_sukuk_matured' })
  }
  rows.push({ label: '  OB LT Investments Settled',          key: 'cf_ob_lt_invest_settled' })
  rows.push({ label: '  OB LT Investment Dividends',         key: 'cf_ob_lt_invest_dividends' })
  rows.push({ label: '  OB Other LT Assets Settled',         key: 'cf_ob_other_lt_settled' })
  rows.push({ label: '  OB ROU Assets Settled',              key: 'cf_ob_rou_settled' })
  rows.push({ label: 'Net Investing Cash Flow', key: 'cf_net_investing', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ section: 'Financing Activities' })
  rows.push({ label: '  FA Bank Loan Drawdown',      key: 'cf_fa_loan_drawdown' })
  rows.push({ label: '  FA Bank Loan Repayment',     key: 'cf_fa_loan_repayment' })
  rows.push({ label: '  FA Bank Loan Interest Paid', key: 'cf_fa_loan_interest' })
  rows.push({ label: '  Equity Injection (FA)',       key: 'cf_fa_equity_injection' })
  for (const sk of loanStreams) {
    rows.push({ label: `  ${STREAM_LABELS[sk]??sk} Equity Injection`, key: `cf_equity_injection_${sk}` })
  }
  rows.push({ label: '  Total Portfolio Equity Injection',  key: 'cf_total_portfolio_equity_injection' })
  rows.push({ label: '  OB LT Bank Loan Principal Repaid',  key: 'cf_ob_lt_bank_loan_paid' })
  rows.push({ label: '  OB LT Bank Loan Interest Paid',     key: 'cf_ob_lt_bank_interest_paid' })
  rows.push({ label: '  OB Lease Rent Principal Paid',      key: 'cf_ob_lease_rent_paid' })
  rows.push({ label: '  OB Lease Rent Interest Paid',       key: 'cf_ob_lease_interest_paid' })
  rows.push({ label: '  OB Other LT Liabilities Paid',      key: 'cf_ob_other_lt_liab_paid' })
  rows.push({ label: '  OB Dividends Paid',                 key: 'cf_ob_dividends_paid' })
  rows.push({ label: '  Employee Profit Share Paid',            key: 'cf_employee_profit_share_paid' })
  rows.push({ label: '  Shareholders First Dividend Paid',      key: 'cf_shareholders_first_div_paid' })
  rows.push({ label: '  Board of Directors Profit Share Paid',  key: 'cf_board_profit_share_paid' })
  rows.push({ label: '  Shareholders Dividend Paid',            key: 'cf_shareholders_div_paid' })
  rows.push({ label: '  Sukuk Issuance — Proceeds Received',  key: 'cf_sukuk_proceeds_received' })
  rows.push({ label: '  Sukuk Issuance — Distribution Paid',  key: 'cf_sukuk_distribution_paid' })
  rows.push({ label: '  Sukuk Issuance — Principal Repaid',   key: 'cf_sukuk_principal_repaid' })
  rows.push({ label: '  Sukuk Issuance — Issuance Cost (Cash)',key: 'cf_sukuk_issuance_cost_cash' })
  rows.push({ label: 'Net Financing Cash Flow', key: 'cf_net_financing', isTotal: true })
  rows.push({ spacer: true })

  rows.push({ label: 'Net Change in Cash',          key: 'cf_net_change' })
  rows.push({ label: 'Cumulative Cash Balance',      key: 'cf_cumulative_cash', isTotal: true })

  return rows
})
</script>