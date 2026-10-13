<template>
  <Head :title="`Financial Studies — ${company.name}`" />
  <AuthenticatedLayout>
    <div class="min-h-screen fv-bg">

      <!-- ══ PAGE HEADER ══════════════════════════════════════════════════════ -->
      <div class="bg-[#0c203d] border-b border-[#1490A8]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">

          <Link :href="route('companies.show', company.id)"
            class="inline-flex items-center gap-2 text-sm fv-text-muted hover:fv-text-primary transition-colors mb-4">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Back to {{ company.name }}
          </Link>

          <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="flex items-center gap-3">
              <div class="fv-avatar">{{ company.name.charAt(0).toUpperCase() }}</div>
              <div>
                <p class="text-xs font-semibold text-blue-400 uppercase tracking-widest mb-0.5">{{ company.name }}</p>
                <h1 class="text-2xl font-bold fv-text-primary">Financial Studies</h1>
              </div>
            </div>
            <button @click="openCreateModal()" :disabled="!canStartStudy"
              :title="!canStartStudy ? 'Complete the required setup first' : ''"
              :class="['inline-flex items-center gap-2 text-sm font-semibold px-5 py-2.5 rounded-lg transition-colors',
                canStartStudy ? 'bg-blue-600 hover:bg-blue-700 text-white' : 'bg-white/5 fv-text-muted cursor-not-allowed']">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
              </svg>
              New Study
            </button>
          </div>

          <!-- TABS -->
          <div class="flex gap-1 mt-6">
            <button @click="activeTab = 'annual'"
              :class="['px-5 py-2.5 text-sm font-semibold rounded-t-lg border-b-2 transition-colors',
                activeTab === 'annual' ? 'border-blue-500 text-blue-400 fv-card-bg' : 'border-transparent fv-text-muted hover:fv-text-primary']">
              <div class="flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                </svg>
                Annual Financial Plan
                <span class="text-xs px-1.5 py-0.5 rounded-full"
                  :class="activeTab === 'annual' ? 'bg-blue-600/30 text-blue-300' : 'bg-white/5 fv-text-muted'">
                  {{ annualStudies.length }}
                </span>
              </div>
            </button>
            <button @click="activeTab = 'multiyear'"
              :class="['px-5 py-2.5 text-sm font-semibold rounded-t-lg border-b-2 transition-colors',
                activeTab === 'multiyear' ? 'border-purple-500 text-purple-400 fv-card-bg' : 'border-transparent fv-text-muted hover:fv-text-primary']">
              <div class="flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"/>
                </svg>
                Multi-Year Plan
                <span class="text-xs px-1.5 py-0.5 rounded-full"
                  :class="activeTab === 'multiyear' ? 'bg-purple-600/30 text-purple-300' : 'bg-white/5 fv-text-muted'">
                  {{ multiYearStudies.length }}
                </span>
              </div>
            </button>
          </div>
        </div>
      </div>

      <!-- ══ MAIN CONTENT ════════════════════════════════════════════════════ -->
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

        <!-- Flash -->
        <div v-if="$page.props.flash?.success"
          class="flex items-center gap-3 bg-emerald-900/30 border border-emerald-700/40 text-emerald-400 text-sm rounded-lg px-4 py-3 mb-6">
          <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
          </svg>
          {{ $page.props.flash.success }}
        </div>

        <!-- ══ READINESS BAR ═════════════════════════════════════════════════ -->
        <div v-if="canStartStudy" class="flex items-center gap-2 mb-6">
          <span class="inline-flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-full
            bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
            </svg>
            Company setup complete — ready to create studies
          </span>
        </div>

        <div v-else class="mb-6">
          <div class="fv-card-bg border border-amber-500/30 rounded-xl overflow-hidden">
            <button type="button" @click="readinessExpanded = !readinessExpanded"
              class="w-full flex items-center gap-3 px-4 py-3 text-left transition-colors hover:bg-amber-500/5">
              <div class="w-6 h-6 rounded-md bg-amber-500/15 border border-amber-500/30 flex items-center justify-center flex-shrink-0">
                <svg class="w-3.5 h-3.5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                </svg>
              </div>
              <div class="flex-1 min-w-0">
                <span class="text-sm font-semibold text-amber-400">Setup incomplete</span>
                <span class="text-xs fv-text-muted ml-2">
                  {{ missingWarnings.length }} item{{ missingWarnings.length !== 1 ? 's' : '' }} still needed before you can create a study
                </span>
              </div>
              <div v-if="!readinessExpanded" class="hidden sm:flex items-center gap-1.5 flex-shrink-0">
                <span v-for="w in missingWarnings" :key="w.label"
                  class="text-xs px-2 py-0.5 rounded-full bg-red-500/10 text-red-400 border border-red-500/20 font-medium truncate max-w-[120px]">
                  {{ w.label }}
                </span>
              </div>
              <Link :href="route('company.settings.index', company.id)" @click.stop
                class="hidden sm:inline-flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-lg
                  bg-amber-500/10 text-amber-400 border border-amber-500/20 hover:bg-amber-500/20 transition-colors flex-shrink-0">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
                Settings
              </Link>
              <svg :class="['w-4 h-4 fv-text-muted flex-shrink-0 transition-transform', readinessExpanded ? 'rotate-180' : '']"
                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
              </svg>
            </button>
            <Transition enter-active-class="transition-all duration-200 ease-out" enter-from-class="opacity-0 max-h-0"
              enter-to-class="opacity-100 max-h-96" leave-active-class="transition-all duration-150 ease-in"
              leave-from-class="opacity-100 max-h-96" leave-to-class="opacity-0 max-h-0">
              <div v-if="readinessExpanded" class="border-t border-amber-500/20 overflow-hidden">
                <div v-for="(w, i) in missingWarnings" :key="i" class="flex items-center gap-3 px-4 py-2.5"
                  :class="i < missingWarnings.length - 1 ? 'border-b fv-border' : ''">
                  <div class="w-4 h-4 rounded-full bg-red-500/15 border border-red-500/30 flex items-center justify-center flex-shrink-0">
                    <svg class="w-2.5 h-2.5 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                  </div>
                  <div class="flex-1 min-w-0">
                    <span class="text-sm font-semibold fv-text-primary">{{ w.label }}</span>
                    <span class="text-xs fv-text-muted ml-2">{{ w.description }}</span>
                  </div>
                </div>
              </div>
            </Transition>
          </div>
        </div>

        <!-- ══ ANNUAL TAB ══════════════════════════════════════════════════════ -->
        <div v-if="activeTab === 'annual'">
          <div class="fv-card-bg border fv-border rounded-xl px-5 py-4 mb-6 flex items-start gap-3">
            <div class="w-8 h-8 rounded-lg bg-blue-600/15 border border-blue-600/25 flex items-center justify-center flex-shrink-0 mt-0.5">
              <svg class="w-4 h-4 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
              </svg>
            </div>
            <div>
              <p class="text-sm font-semibold fv-text-primary mb-0.5">Annual Financial Plan</p>
              <p class="text-xs fv-text-muted leading-relaxed">
                Single-year plan with monthly projections. After the year ends, insert actual results to get a
                <span class="text-blue-400 font-medium">Plan vs. Actual variance analysis</span>.
              </p>
            </div>
          </div>

          <div v-if="annualStudies.length === 0"
            class="flex flex-col items-center justify-center py-24 fv-card-bg border fv-border border-dashed rounded-xl text-center">
            <div class="w-14 h-14 bg-blue-600/10 border border-blue-600/20 rounded-2xl flex items-center justify-center mb-4">
              <svg class="w-7 h-7 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                  d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
              </svg>
            </div>
            <h3 class="text-lg font-semibold fv-text-primary mb-1">No Annual Plans Yet</h3>
            <p class="fv-text-muted text-sm mb-6 max-w-sm">Create your first annual financial plan for {{ company.name }}.</p>
            <button v-if="canStartStudy" @click="openCreateModal('annual')"
              class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold px-5 py-2.5 rounded-lg transition-colors">
              Create Annual Plan
            </button>
            <p v-else class="text-xs text-amber-400 font-medium">⚠ Complete the required setup above first.</p>
          </div>

          <!-- ── YEAR-GROUPED COLLAPSIBLE TABLES (annual) ──────────────────── -->
          <div v-else class="space-y-4">
            <div v-for="group in annualGroupedByYear" :key="group.year" class="fv-card-bg border fv-border rounded-xl overflow-hidden">

              <!-- ▸ Collapsible year header row -->
              <button type="button"
                @click="toggleYear('annual', group.year)"
                class="w-full flex items-center gap-3 px-5 py-3.5 text-left hover:bg-white/[0.02] transition-colors">

                <!-- Chevron -->
                <svg :class="['w-4 h-4 fv-text-muted flex-shrink-0 transition-transform duration-200',
                    isYearOpen('annual', group.year) ? 'rotate-0' : '-rotate-90']"
                  fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/>
                </svg>

                <!-- Year pill -->
                <span class="text-sm font-bold px-3 py-1 rounded-md bg-blue-600/15 text-blue-300 border border-blue-600/25">
                  {{ group.year }}
                </span>

                <!-- Count -->
                <span class="text-xs fv-text-muted">
                  {{ group.studies.length }} {{ group.studies.length === 1 ? 'study' : 'studies' }}
                </span>

                <!-- Right side summary pills -->
                <div class="ml-auto flex items-center gap-2">
                  <span v-if="countByStage(group.studies, 'complete') > 0"
                    class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-400 border border-emerald-500/25">
                    {{ countByStage(group.studies, 'complete') }} Complete
                  </span>
                  <span v-if="countByStage(group.studies, 'inprogress') > 0"
                    class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-400 border border-amber-500/25">
                    {{ countByStage(group.studies, 'inprogress') }} In Progress
                  </span>
                </div>
              </button>

              <!-- ▸ Table body — collapsible -->
              <Transition
                enter-active-class="transition-all duration-200 ease-out"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition-all duration-150 ease-in"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0">
                <div v-if="isYearOpen('annual', group.year)">
                  <table class="w-full text-sm">
                    <thead>
                      <tr class="border-t border-b border-white/5 bg-white/[0.02]">
                        <th class="text-center px-3 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider w-10"
                          title="Set as active dashboard study">
                          <svg class="w-3.5 h-3.5 mx-auto text-cyan-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                          </svg>
                        </th>
                        <th class="text-left px-5 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider">Study Name</th>
                        <th class="text-left px-4 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider w-28">Period</th>
                        <th class="text-left px-4 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider w-56">Progress</th>
                        <th class="text-left px-4 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider w-44">Created / Modified</th>
                        <th class="text-right px-5 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider">Actions</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="(study, idx) in group.studies" :key="study.id"
                        :class="['transition-colors hover:bg-cyan-900/50',
                          study.is_dashboard_study ? 'bg-blue-800/50' : '',
                          idx < group.studies.length - 1 ? 'border-b border-white/[0.06]' : '']">

                        <!-- Dashboard radio -->
                        <td class="px-3 py-3.5 text-center">
                          <button
                            @click="setActiveDashboard(study)"
                            :disabled="activating === study.id"
                            :title="study.is_dashboard_study ? 'Active dashboard study' : 'Set as active dashboard study'"
                            class="relative inline-flex items-center justify-center w-5 h-5 rounded-full border-2 transition-all focus:outline-none"
                            :class="study.is_dashboard_study
                              ? 'border-cyan-400 bg-cyan-400/15 cursor-default'
                              : 'border-white/20 bg-transparent hover:border-cyan-500/60 hover:bg-cyan-500/10 cursor-pointer'">
                            <!-- filled dot when active -->
                            <span v-if="study.is_dashboard_study"
                              class="w-2 h-2 rounded-full bg-cyan-400 block" />
                            <!-- spinner when activating this row -->
                            <svg v-else-if="activating === study.id"
                              class="w-3 h-3 animate-spin text-cyan-400" fill="none" viewBox="0 0 24 24">
                              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                            </svg>
                          </button>
                        </td>

                        <!-- Name + streams -->
                        <td class="px-5 py-3.5">
                          <div class="flex items-center gap-2 mb-1.5">
                            <div class="font-semibold fv-text-primary text-sm leading-snug">{{ study.name }}</div>
                            <span v-if="study.is_dashboard_study"
                              class="inline-flex items-center gap-1 text-[10px] font-bold px-1.5 py-0.5 rounded-full
                                bg-cyan-500/15 text-cyan-400 border border-cyan-500/30 whitespace-nowrap">
                              <svg class="w-2.5 h-2.5" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/>
                              </svg>
                              Dashboard
                            </span>
                          </div>
                          <div class="flex flex-wrap gap-1">
                            <span v-for="stream in study.revenue_streams.slice(0, 4)" :key="stream"
                              class="text-[10px] px-1.5 py-0.5 rounded bg-blue-600/15 text-blue-300 border border-blue-600/20 font-medium">
                              {{ formatStream(stream) }}
                            </span>
                            <span v-if="study.revenue_streams.length > 4"
                              class="text-[10px] px-1.5 py-0.5 rounded bg-white/5 fv-text-muted border border-white/10 font-medium">
                              +{{ study.revenue_streams.length - 4 }}
                            </span>
                          </div>
                        </td>

                        <!-- Period -->
                        <td class="px-4 py-3.5">
                          <div class="text-xs">
                            <div class="font-semibold fv-text-primary">{{ formatDate(study.study_start_date) }}</div>
                            <div class="fv-text-muted mt-0.5">→ {{ formatDate(study.study_end_date) }}</div>
                          </div>
                        </td>

                        <!-- Progress dashes + stage badge -->
                        <td class="px-4 py-3.5">
                          <div class="flex items-center gap-1 mb-1.5">
                            <template v-for="(step, si) in wizardSteps(study)" :key="si">
                              <div :title="step.label"
                                :class="['h-1.5 rounded-full cursor-default transition-all',
                                  step.wide ? 'flex-[2]' : 'flex-1',
                                  step.done ? 'bg-blue-500' : step.current ? 'bg-blue-400/40' : 'bg-white/10']">
                              </div>
                            </template>
                          </div>
                          <div class="flex items-center gap-2">
                            <span :class="['text-[10px] font-semibold px-2 py-0.5 rounded-full border', stageLabel(study).cls]">
                              {{ stageLabel(study).text }}
                            </span>
                            <span class="text-[10px] fv-text-muted">{{ stageLabel(study).detail }}</span>
                          </div>
                        </td>

                        <!-- Created / Modified — with user names -->
                        <td class="px-4 py-3.5">
                          <div class="space-y-1">
                            <!-- Created by -->
                            <div class="flex items-center gap-1.5 text-xs">
                              <svg class="w-3 h-3 text-blue-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/>
                              </svg>
                              <span class="fv-text-muted">{{ formatRelative(study.created_at) }}</span>
                              <span v-if="study.created_by_name"
                                class="fv-text-primary font-medium truncate max-w-[90px]"
                                :title="study.created_by_name">
                                · {{ study.created_by_name }}
                              </span>
                            </div>
                            <!-- Last modified by (only show if different from created_at) -->
                            <div v-if="study.updated_by_name && study.updated_at !== study.created_at"
                              class="flex items-center gap-1.5 text-xs">
                              <svg class="w-3 h-3 text-amber-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                              </svg>
                              <span class="fv-text-muted">{{ formatRelative(study.updated_at) }}</span>
                              <span class="fv-text-primary font-medium truncate max-w-[90px]"
                                :title="study.updated_by_name">
                                · {{ study.updated_by_name }}
                              </span>
                            </div>
                          </div>
                        </td>

                        <!-- Actions -->
                        <td class="px-5 py-3.5">
                          <div class="flex items-center justify-end gap-1.5 flex-wrap">

                            <!-- Continue / Edit study -->
                            <Link :href="studyEntryUrl(study)"
                              title="Continue building this study"
                              class="fv-action-btn inline-flex items-center justify-center w-8 h-8 rounded-lg
                                bg-[#1e3a5f] border border-indigo-500/50 text-[#a5b4fc] hover:bg-indigo-600/25 transition-colors">
                              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                              </svg>
                            </Link>

                            <!-- Results — always show if study has results -->
                            <Link
                              v-if="study.has_results"
                              :href="route('company.financial-studies.results', { company: company.id, study: study.id })"
                              title="View Financial Results"
                              class="inline-flex items-center gap-1 text-[11px] font-semibold px-2.5 py-1.5 rounded-lg
                                bg-emerald-600/15 border border-emerald-500/40 text-emerald-400 hover:bg-emerald-600/25 transition-colors whitespace-nowrap">
                              <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                              </svg>
                              Results
                            </Link>

                            <!-- Actuals — annual only, only when results exist -->
                            <Link
                              v-if="study.has_results"
                              :href="route('company.financial-studies.actuals', { company: company.id, study: study.id })"
                              title="Enter Actual Results"
                              class="inline-flex items-center gap-1 text-[11px] font-semibold px-2.5 py-1.5 rounded-lg
                                bg-blue-600/15 border border-blue-500/40 text-blue-300 hover:bg-blue-600/25 transition-colors whitespace-nowrap">
                              <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
                              </svg>
                              Actuals
                            </Link>

                            <!-- Variance — annual only, only when results exist -->
                            <Link
                              v-if="study.has_results"
                              :href="route('company.financial-studies.variance', { company: company.id, study: study.id })"
                              title="Plan vs Actual Variance"
                              class="inline-flex items-center gap-1 text-[11px] font-semibold px-2.5 py-1.5 rounded-lg
                                bg-amber-600/15 border border-amber-500/40 text-amber-300 hover:bg-amber-600/25 transition-colors whitespace-nowrap">
                              <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M13 17h8m0 0V9m0 8l-8-8-4 4-6-6"/>
                              </svg>
                              Variance
                            </Link>

                            <!-- Copy / Duplicate -->
                            <button @click="openCopyModal(study)" title="Duplicate this study as a new scenario"
                              class="inline-flex items-center justify-center w-8 h-8 rounded-lg
                                bg-white/5 border border-white/10 fv-text-muted hover:bg-white/10 hover:fv-text-primary transition-colors">
                              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                              </svg>
                            </button>

                            <!-- Delete -->
                            <button @click="confirmDelete(study)" title="Delete study"
                              class="inline-flex items-center justify-center w-8 h-8 rounded-lg
                                bg-red-600/10 border border-red-500/20 text-red-400 hover:bg-red-600/20 transition-colors">
                              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                              </svg>
                            </button>
                          </div>
                        </td>

                      </tr>
                    </tbody>
                  </table>
                </div>
              </Transition>

            </div>
          </div>
        </div>

        <!-- ══ MULTI-YEAR TAB ══════════════════════════════════════════════════ -->
        <div v-if="activeTab === 'multiyear'">
          <div class="fv-card-bg border fv-border rounded-xl px-5 py-4 mb-6 flex items-start gap-3">
            <div class="w-8 h-8 rounded-lg bg-purple-600/15 border border-purple-600/25 flex items-center justify-center flex-shrink-0 mt-0.5">
              <svg class="w-4 h-4 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
              </svg>
            </div>
            <div>
              <p class="text-sm font-semibold fv-text-primary mb-0.5">Multi-Year Plan</p>
              <p class="text-xs fv-text-muted leading-relaxed">
                2–10 year projection used for
                <span class="text-purple-400 font-medium">valuation and feasibility studies</span>
                (IRR, NPV, Payback Period). Actual results are not applied here.
              </p>
            </div>
          </div>

          <div v-if="multiYearStudies.length === 0"
            class="flex flex-col items-center justify-center py-24 fv-card-bg border fv-border border-dashed rounded-xl text-center">
            <div class="w-14 h-14 bg-purple-600/10 border border-purple-600/20 rounded-2xl flex items-center justify-center mb-4">
              <svg class="w-7 h-7 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                  d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"/>
              </svg>
            </div>
            <h3 class="text-lg font-semibold fv-text-primary mb-1">No Multi-Year Plans Yet</h3>
            <p class="fv-text-muted text-sm mb-6 max-w-sm">Create a multi-year plan for valuation or feasibility purposes.</p>
            <button v-if="canStartStudy" @click="openCreateModal('multiyear')"
              class="bg-purple-600 hover:bg-purple-700 text-white text-sm font-semibold px-5 py-2.5 rounded-lg transition-colors">
              Create Multi-Year Plan
            </button>
            <p v-else class="text-xs text-amber-400 font-medium">⚠ Complete the required setup above first.</p>
          </div>

          <!-- ── YEAR-GROUPED COLLAPSIBLE TABLES (multiyear) ───────────────── -->
          <div v-else class="space-y-4">
            <div v-for="group in multiYearGroupedByYear" :key="group.year" class="fv-card-bg border fv-border rounded-xl overflow-hidden">

              <!-- Collapsible year header -->
              <button type="button"
                @click="toggleYear('multiyear', group.year)"
                class="w-full flex items-center gap-3 px-5 py-3.5 text-left hover:bg-white/[0.02] transition-colors">
                <svg :class="['w-4 h-4 fv-text-muted flex-shrink-0 transition-transform duration-200',
                    isYearOpen('multiyear', group.year) ? 'rotate-0' : '-rotate-90']"
                  fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/>
                </svg>
                <span class="text-sm font-bold px-3 py-1 rounded-md bg-purple-600/15 text-purple-300 border border-purple-600/25">
                  {{ group.year }}
                </span>
                <span class="text-xs fv-text-muted">
                  {{ group.studies.length }} {{ group.studies.length === 1 ? 'study' : 'studies' }}
                </span>
                <div class="ml-auto flex items-center gap-2">
                  <span v-if="countByStage(group.studies, 'complete') > 0"
                    class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-400 border border-emerald-500/25">
                    {{ countByStage(group.studies, 'complete') }} Complete
                  </span>
                  <span v-if="countByStage(group.studies, 'inprogress') > 0"
                    class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-400 border border-amber-500/25">
                    {{ countByStage(group.studies, 'inprogress') }} In Progress
                  </span>
                </div>
              </button>

              <!-- Table body -->
              <Transition enter-active-class="transition-all duration-200 ease-out" enter-from-class="opacity-0"
                enter-to-class="opacity-100" leave-active-class="transition-all duration-150 ease-in"
                leave-from-class="opacity-100" leave-to-class="opacity-0">
                <div v-if="isYearOpen('multiyear', group.year)">
                  <table class="w-full text-sm">
                    <thead>
                      <tr class="border-t border-b border-white/5 bg-white/[0.02]">
                        <th class="text-center px-3 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider w-10"
                          title="Set as active dashboard study">
                          <svg class="w-3.5 h-3.5 mx-auto text-cyan-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                          </svg>
                        </th>
                        <th class="text-left px-5 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider">Study Name</th>
                        <th class="text-left px-4 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider w-28">Period</th>
                        <th class="text-left px-4 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider w-56">Progress</th>
                        <th class="text-left px-4 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider w-44">Created / Modified</th>
                        <th class="text-right px-5 py-2.5 text-[11px] font-semibold fv-text-muted uppercase tracking-wider">Actions</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="(study, idx) in group.studies" :key="study.id"
                        :class="['transition-colors hover:bg-white/[0.025]',
                          study.is_dashboard_study ? 'bg-cyan-900/10' : '',
                          idx < group.studies.length - 1 ? 'border-b border-white/[0.06]' : '']">

                        <!-- Dashboard radio -->
                        <td class="px-3 py-3.5 text-center">
                          <button
                            @click="setActiveDashboard(study)"
                            :disabled="activating === study.id"
                            :title="study.is_dashboard_study ? 'Active dashboard study' : 'Set as active dashboard study'"
                            class="relative inline-flex items-center justify-center w-5 h-5 rounded-full border-2 transition-all focus:outline-none"
                            :class="study.is_dashboard_study
                              ? 'border-cyan-400 bg-cyan-400/15 cursor-default'
                              : 'border-white/20 bg-transparent hover:border-cyan-500/60 hover:bg-cyan-500/10 cursor-pointer'">
                            <span v-if="study.is_dashboard_study"
                              class="w-2 h-2 rounded-full bg-cyan-400 block" />
                            <svg v-else-if="activating === study.id"
                              class="w-3 h-3 animate-spin text-cyan-400" fill="none" viewBox="0 0 24 24">
                              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                            </svg>
                          </button>
                        </td>

                        <!-- Name + duration + streams -->
                        <td class="px-5 py-3.5">
                          <div class="flex items-center gap-2 mb-1">
                            <div class="font-semibold fv-text-primary text-sm leading-snug">{{ study.name }}</div>
                            <span v-if="study.is_dashboard_study"
                              class="inline-flex items-center gap-1 text-[10px] font-bold px-1.5 py-0.5 rounded-full
                                bg-cyan-500/15 text-cyan-400 border border-cyan-500/30 whitespace-nowrap">
                              <svg class="w-2.5 h-2.5" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/>
                              </svg>
                              Dashboard
                            </span>
                          </div>
                          <div class="flex flex-wrap gap-1 mb-1">
                            <span class="text-[10px] px-1.5 py-0.5 rounded bg-purple-600/15 text-purple-300 border border-purple-600/20 font-medium">
                              {{ study.duration_years }}yr plan
                            </span>
                          </div>
                          <div class="flex flex-wrap gap-1">
                            <span v-for="stream in study.revenue_streams.slice(0, 4)" :key="stream"
                              class="text-[10px] px-1.5 py-0.5 rounded bg-purple-600/10 text-purple-300 border border-purple-600/15 font-medium">
                              {{ formatStream(stream) }}
                            </span>
                            <span v-if="study.revenue_streams.length > 4"
                              class="text-[10px] px-1.5 py-0.5 rounded bg-white/5 fv-text-muted border border-white/10 font-medium">
                              +{{ study.revenue_streams.length - 4 }}
                            </span>
                          </div>
                        </td>

                        <!-- Period -->
                        <td class="px-4 py-3.5">
                          <div class="text-xs">
                            <div class="font-semibold fv-text-primary">{{ formatDate(study.study_start_date) }}</div>
                            <div class="fv-text-muted mt-0.5">→ {{ formatDate(study.study_end_date) }}</div>
                          </div>
                        </td>

                        <!-- Progress dashes + badge -->
                        <td class="px-4 py-3.5">
                          <div class="flex items-center gap-1 mb-1.5">
                            <template v-for="(step, si) in wizardSteps(study)" :key="si">
                              <div :title="step.label"
                                :class="['h-1.5 rounded-full cursor-default transition-all',
                                  step.wide ? 'flex-[2]' : 'flex-1',
                                  step.done ? 'bg-purple-500' : step.current ? 'bg-purple-400/40' : 'bg-white/10']">
                              </div>
                            </template>
                          </div>
                          <div class="flex items-center gap-2">
                            <span :class="['text-[10px] font-semibold px-2 py-0.5 rounded-full border', stageLabel(study).cls]">
                              {{ stageLabel(study).text }}
                            </span>
                            <span class="text-[10px] fv-text-muted">{{ stageLabel(study).detail }}</span>
                          </div>
                        </td>

                        <!-- Created / Modified -->
                        <td class="px-4 py-3.5">
                          <div class="space-y-1">
                            <div class="flex items-center gap-1.5 text-xs">
                              <svg class="w-3 h-3 text-purple-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/>
                              </svg>
                              <span class="fv-text-muted">{{ formatRelative(study.created_at) }}</span>
                              <span v-if="study.created_by_name"
                                class="fv-text-primary font-medium truncate max-w-[90px]"
                                :title="study.created_by_name">
                                · {{ study.created_by_name }}
                              </span>
                            </div>
                            <div v-if="study.updated_by_name && study.updated_at !== study.created_at"
                              class="flex items-center gap-1.5 text-xs">
                              <svg class="w-3 h-3 text-amber-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                              </svg>
                              <span class="fv-text-muted">{{ formatRelative(study.updated_at) }}</span>
                              <span class="fv-text-primary font-medium truncate max-w-[90px]"
                                :title="study.updated_by_name">
                                · {{ study.updated_by_name }}
                              </span>
                            </div>
                          </div>
                        </td>

                        <!-- Actions (multiyear: no Actuals / Variance) -->
                        <td class="px-5 py-3.5">
                          <div class="flex items-center justify-end gap-1.5 flex-wrap">

                            <!-- Continue / Edit -->
                            <Link :href="studyEntryUrl(study)" title="Continue building this study"
                              class="inline-flex items-center justify-center w-8 h-8 rounded-lg
                                bg-[#1e3a5f] border border-indigo-500/50 text-[#a5b4fc] hover:bg-indigo-600/25 transition-colors">
                              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                              </svg>
                            </Link>

                            <!-- Results -->
                            <Link v-if="study.has_results"
                              :href="route('company.financial-studies.results', { company: company.id, study: study.id })"
                              title="View Financial Results"
                              class="inline-flex items-center gap-1 text-[11px] font-semibold px-2.5 py-1.5 rounded-lg
                                bg-emerald-600/15 border border-emerald-500/40 text-emerald-400 hover:bg-emerald-600/25 transition-colors whitespace-nowrap">
                              <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                              </svg>
                              Results
                            </Link>

                            <!-- Copy -->
                            <button @click="openCopyModal(study)" title="Duplicate this study"
                              class="inline-flex items-center justify-center w-8 h-8 rounded-lg
                                bg-white/5 border border-white/10 fv-text-muted hover:bg-white/10 hover:fv-text-primary transition-colors">
                              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                              </svg>
                            </button>

                            <!-- Delete -->
                            <button @click="confirmDelete(study)" title="Delete study"
                              class="inline-flex items-center justify-center w-8 h-8 rounded-lg
                                bg-red-600/10 border border-red-500/20 text-red-400 hover:bg-red-600/20 transition-colors">
                              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                              </svg>
                            </button>
                          </div>
                        </td>

                      </tr>
                    </tbody>
                  </table>
                </div>
              </Transition>

            </div>
          </div>
        </div>

      </div>
    </div>

    <!-- ══ CREATE MODAL ════════════════════════════════════════════════════════ -->
    <Transition name="modal">
      <div v-if="createModal.show" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" @click="createModal.show = false"></div>
        <div class="relative fv-modal z-10 w-full max-w-lg rounded-xl p-6">
          <h3 class="text-lg font-bold fv-text-primary mb-1">Create New Study</h3>
          <p class="fv-text-muted text-sm mb-6">Choose the type of financial study you want to create.</p>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
            <button @click="goCreate('annual')"
              :class="['text-left p-4 rounded-xl border-2 transition-all',
                createModal.selected === 'annual' ? 'border-blue-500 bg-blue-600/10' : 'fv-border fv-card-bg hover:border-blue-500/50']">
              <div class="w-10 h-10 rounded-lg bg-blue-600/15 border border-blue-600/25 flex items-center justify-center mb-3">
                <svg class="w-5 h-5 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                </svg>
              </div>
              <p class="text-sm font-bold fv-text-primary mb-1">Annual Financial Plan</p>
              <p class="text-xs fv-text-muted leading-relaxed">1-year monthly plan. Supports Plan vs. Actual variance after year-end.</p>
            </button>
            <button @click="goCreate('multiyear')"
              :class="['text-left p-4 rounded-xl border-2 transition-all',
                createModal.selected === 'multiyear' ? 'border-purple-500 bg-purple-600/10' : 'fv-border fv-card-bg hover:border-purple-500/50']">
              <div class="w-10 h-10 rounded-lg bg-purple-600/15 border border-purple-600/25 flex items-center justify-center mb-3">
                <svg class="w-5 h-5 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"/>
                </svg>
              </div>
              <p class="text-sm font-bold fv-text-primary mb-1">Multi-Year Plan</p>
              <p class="text-xs fv-text-muted leading-relaxed">2–10 year projection for valuation, IRR, NPV & feasibility studies.</p>
            </button>
          </div>
          <div class="flex justify-end">
            <button @click="createModal.show = false" class="fv-btn-secondary text-sm px-4 py-2 rounded-lg">Cancel</button>
          </div>
        </div>
      </div>
    </Transition>

    <!-- ══ COPY MODAL ════════════════════════════════════════════════════════ -->
    <Teleport to="body">
      <div v-if="copyModal.show"
        class="fixed inset-0 z-[100] flex items-center justify-center p-4"
        @click.self="copyModal.show = false">
        <div class="absolute inset-0 bg-black/70 backdrop-blur-sm"></div>
        <div class="relative z-10 w-full max-w-md fv-modal rounded-2xl shadow-2xl p-6">

          <div class="flex items-center justify-center w-12 h-12 rounded-full bg-blue-900/40 border border-blue-700/50 mx-auto mb-4">
            <svg class="w-6 h-6 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
            </svg>
          </div>

          <h3 class="text-lg font-bold fv-text-primary text-center mb-1">Duplicate Study</h3>
          <p class="fv-text-muted text-xs text-center mb-4">
            All inputs, assumptions, and projections will be copied.<br>
            Calculated results will <span class="text-amber-400 font-semibold">not</span> be copied — you'll need to re-run calculations on the new copy.
          </p>

          <div class="fv-card-bg border fv-border rounded-lg px-3 py-2 mb-4 flex items-center gap-2">
            <svg class="w-3.5 h-3.5 fv-text-muted flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
            <span class="text-xs fv-text-muted">Copying:</span>
            <span class="text-xs fv-text-primary font-semibold truncate">{{ copyModal.study?.name }}</span>
          </div>

          <label class="block text-xs fv-text-muted mb-1.5">
            New study name <span class="text-red-400">*</span>
          </label>
          <input
            v-model="copyModal.newName"
            type="text"
            placeholder="e.g. FY 2025 Plan — Optimistic Scenario"
            class="fv-input w-full rounded-lg px-4 py-2.5 text-sm"
            :class="copyModal.nameError ? 'border-red-500/60' : ''"
            @keyup.enter="executeCopy"
          />
          <p v-if="copyModal.nameError" class="text-xs text-red-400 mt-1.5">{{ copyModal.nameError }}</p>

          <div class="flex gap-3 mt-5">
            <button @click="copyModal.show = false; copyModal.newName = ''; copyModal.nameError = ''"
              class="flex-1 fv-btn-secondary text-sm px-4 py-2.5 rounded-lg">
              Cancel
            </button>
            <button @click="executeCopy"
              :disabled="!copyModal.newName.trim() || copyModal.loading"
              :class="['flex-1 text-sm font-semibold px-4 py-2.5 rounded-lg transition-colors inline-flex items-center justify-center gap-2',
                copyModal.newName.trim() && !copyModal.loading
                  ? 'bg-blue-600 hover:bg-blue-700 text-white'
                  : 'bg-white/5 fv-text-muted cursor-not-allowed']">
              <svg v-if="copyModal.loading" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
              </svg>
              {{ copyModal.loading ? 'Duplicating…' : 'Duplicate Study' }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- ══ DELETE MODAL ════════════════════════════════════════════════════════ -->
    <Teleport to="body">
      <div v-if="deleteModal.show"
        class="fixed inset-0 z-[100] flex items-center justify-center p-4"
        @click.self="deleteModal.show = false">
        <div class="absolute inset-0 bg-black/70 backdrop-blur-sm"></div>
        <div class="relative z-10 w-full max-w-md fv-modal rounded-2xl shadow-2xl p-6">
          <div class="flex items-center justify-center w-12 h-12 rounded-full bg-red-900/40 border border-red-700/50 mx-auto mb-4">
            <svg class="w-6 h-6 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
          </div>
          <h3 class="text-lg font-bold fv-text-primary text-center mb-1">Delete Study</h3>
          <p class="fv-text-muted text-sm text-center mb-1">You are about to permanently delete</p>
          <p class="text-red-400 font-semibold text-center text-base mb-5">{{ deleteModal.study?.name }}</p>
          <p class="fv-text-muted text-xs mb-2">Type <span class="fv-text-primary font-mono font-bold">DELETE</span> to confirm</p>
          <input v-model="deleteModal.confirmation" type="text" placeholder="Type DELETE here..."
            class="fv-input w-full rounded-lg px-4 py-2.5 text-sm mb-4"/>
          <div class="flex gap-3">
            <button @click="deleteModal.show = false; deleteModal.confirmation = ''"
              class="flex-1 fv-btn-secondary text-sm px-4 py-2.5 rounded-lg">Cancel</button>
            <button @click="executeDelete"
              :disabled="deleteModal.confirmation !== 'DELETE' || deleteModal.loading"
              :class="['flex-1 text-sm font-semibold px-4 py-2.5 rounded-lg transition-colors',
                deleteModal.confirmation === 'DELETE' && !deleteModal.loading
                  ? 'bg-red-600 hover:bg-red-700 text-white'
                  : 'bg-white/5 fv-text-muted cursor-not-allowed']">
              <span v-if="deleteModal.loading">Deleting…</span>
              <span v-else>Yes, Delete</span>
            </button>
          </div>
        </div>
      </div>
    </Teleport>

  </AuthenticatedLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
  company:   { type: Object, required: true },
  studies:   { type: Array,  default: () => [] },
  readiness: { type: Object, required: true },
})

// ── Tabs ──────────────────────────────────────────────────────────────────────
const activeTab = ref('annual')

// ── Active dashboard study ────────────────────────────────────────────────────
const activating = ref(null)   // holds the study.id being set, for spinner feedback

// Optimistically flip is_dashboard_study flags in the local studies list,
// then POST to the backend. On error, Inertia will reload props and reset.
function setActiveDashboard(study) {
  if (study.is_dashboard_study || activating.value !== null) return
  activating.value = study.id

  // Optimistic update — flip flags in-place so the UI reacts instantly
  props.studies.forEach(s => { s.is_dashboard_study = (s.id === study.id) })

  router.post(
    route('company.financial-studies.set-active', { company: props.company.id, study: study.id }),
    {},
    {
      preserveScroll: true,
      preserveState:  false,   // let Inertia reload props from server to confirm
      onFinish: () => { activating.value = null },
    }
  )
}

// ── Split by type ─────────────────────────────────────────────────────────────
const annualStudies    = computed(() => props.studies.filter(s => s.study_type === 'annual'))
const multiYearStudies = computed(() => props.studies.filter(s => s.study_type === 'multiyear'))

// ── Group by start year, newest first ────────────────────────────────────────
function groupByYear(studies) {
  const map = {}
  studies.forEach(s => {
    const yr = s.study_start_date
      ? new Date(s.study_start_date).getFullYear()
      : new Date(s.created_at).getFullYear()
    if (!map[yr]) map[yr] = []
    map[yr].push(s)
  })
  return Object.keys(map)
    .map(Number)
    .sort((a, b) => b - a)           // newest year at top
    .map(year => ({ year, studies: map[year] }))
}

const annualGroupedByYear    = computed(() => groupByYear(annualStudies.value))
const multiYearGroupedByYear = computed(() => groupByYear(multiYearStudies.value))

// ── Collapsible year groups — all open by default ────────────────────────────
// Key: `${type}-${year}` → true = open
const collapsedYears = reactive({})

function toggleYear(type, year) {
  const key = `${type}-${year}`
  collapsedYears[key] = !collapsedYears[key]
}

function isYearOpen(type, year) {
  const key = `${type}-${year}`
  // Default: open (undefined = open)
  return collapsedYears[key] !== true
}

// ── Progress helpers ──────────────────────────────────────────────────────────
// 8 wizard steps: Setup → GenAssumptions → Sales → Manpower → Expenses → FixedAssets → OpeningBalance → Results
function wizardSteps(study) {
  const steps = [
    { label: 'Setup',               done: true,                              wide: false },
    { label: 'General Assumptions', done: !!study.has_general_assumptions,   wide: false },
    { label: 'Sales Projections',   done: !!study.has_projection,            wide: true  },
    { label: 'Manpower',            done: !!study.has_manpower,              wide: false },
    { label: 'Expenses',            done: !!study.has_expenses,              wide: false },
    { label: 'Fixed Assets',        done: !!study.has_fixed_assets,         wide: false },
    { label: 'Opening Balance',     done: !!study.has_opening_balance,      wide: false },
    { label: 'Results',             done: !!study.has_results,              wide: false },
  ]
  return steps.map((step, i, arr) => ({
    ...step,
    current: !step.done && (i === 0 || arr[i - 1].done),
  }))
}

function stageLabel(study) {
  if (study.has_results)         return { text: 'Complete',        detail: 'All steps done',               cls: 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30' }
  if (study.has_opening_balance) return { text: 'Opening Balance', detail: 'Ready to calculate results',   cls: 'bg-blue-500/15 text-blue-400 border-blue-500/30' }
  if (study.has_fixed_assets)    return { text: 'Fixed Assets',    detail: 'Opening balance next',         cls: 'bg-blue-500/15 text-blue-300 border-blue-500/30' }
  if (study.has_expenses)        return { text: 'Expenses',        detail: 'Fixed assets next',            cls: 'bg-blue-500/15 text-blue-300 border-blue-500/30' }
  if (study.has_manpower)        return { text: 'Manpower',        detail: 'Expenses next',                cls: 'bg-blue-500/15 text-blue-300 border-blue-500/30' }
  if (study.has_projection)      return { text: 'Projections',     detail: 'Manpower next',                cls: 'bg-indigo-500/15 text-indigo-300 border-indigo-500/30' }
  return                                { text: 'Setup',           detail: 'Projections pending',          cls: 'bg-white/5 fv-text-muted border-white/10' }
}

// Summary pill counts for year header
function countByStage(studies, stage) {
  if (stage === 'complete')   return studies.filter(s => s.has_results).length
  if (stage === 'inprogress') return studies.filter(s => !s.has_results).length
  return 0
}

// ── URL helpers ───────────────────────────────────────────────────────────────
function studyEntryUrl(study) {
  return route('company.financial-studies.general-assumptions', { company: props.company.id, study: study.id })
}

// ── Formatters ────────────────────────────────────────────────────────────────
function formatDate(d) {
  if (!d) return '—'
  return new Date(d).toLocaleDateString('en-GB', { month: 'short', year: 'numeric' })
}

function formatRelative(ts) {
  if (!ts) return '—'
  const diff  = Date.now() - new Date(ts).getTime()
  const mins  = Math.floor(diff / 60000)
  const hours = Math.floor(diff / 3600000)
  const days  = Math.floor(diff / 86400000)
  if (mins  < 1)  return 'Just now'
  if (mins  < 60) return `${mins}m ago`
  if (hours < 24) return `${hours}h ago`
  if (days  < 30) return `${days}d ago`
  return new Date(ts).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
}

const STREAM_LABELS = {
  leasing:            'Leasing',
  ijara_mortgage:     'Ijara',
  direct_factoring:   'D.Factoring',
  reverse_factoring:  'R.Factoring',
  portfolio_mortgage: 'Port.Mortgage',
  micro_finance:      'Microfinance',
  consumer_finance:   'Consumer',
  sukuk:              'Sukuk',
  securitization:     'Securitiz.',
}
function formatStream(s) {
  return STREAM_LABELS[s] ?? s.replace(/_/g, ' ')
}

// ── Readiness ─────────────────────────────────────────────────────────────────
const warnings = computed(() => {
  const r = props.readiness
  const list = [
    { label: 'Manpower Structure', description: 'At least one department must be created in Company Settings.', done: r.has_manpower },
    { label: 'Expense Categories', description: 'At least one expense category must be defined.',               done: r.has_expenses },
    { label: 'Fixed Assets',       description: 'At least one fixed asset type must be defined.',               done: r.has_fixed_assets },
  ]
  if (r.has_microfinance) {
    list.push({ label: 'Microfinance Products', description: 'At least one Microfinance product must be defined.',       done: r.has_micro_products })
    list.push({ label: 'Microfinance Branches', description: 'At least one branch with a start date must be created.',  done: r.has_micro_branches })
  }
  if (r.has_consumer_finance) {
    list.push({ label: 'Consumer Finance Products', description: 'At least one Consumer Finance product must be defined.', done: r.has_consumer_products })
  }
  return list
})
const canStartStudy   = computed(() => warnings.value.every(w => w.done))
const missingWarnings = computed(() => warnings.value.filter(w => !w.done))
const readinessExpanded = ref(false)

// ── Create Modal ──────────────────────────────────────────────────────────────
const createModal = reactive({ show: false, selected: null })
function openCreateModal(preselect = null) {
  if (!canStartStudy.value) return
  createModal.selected = preselect
  createModal.show = true
}
function goCreate(type) {
  createModal.selected = type
  setTimeout(() => {
    createModal.show = false
    router.visit(route('company.financial-studies.create', { company: props.company.id, type }))
  }, 150)
}

// ── Copy Modal ────────────────────────────────────────────────────────────────
const copyModal = reactive({ show: false, study: null, newName: '', nameError: '', loading: false })

function openCopyModal(study) {
  copyModal.study     = study
  copyModal.newName   = `${study.name} — Copy`
  copyModal.nameError = ''
  copyModal.loading   = false
  copyModal.show      = true
}

function executeCopy() {
  if (!copyModal.newName.trim() || copyModal.loading) return
  copyModal.nameError = ''
  copyModal.loading   = true
  router.post(
    route('company.financial-studies.copy', { company: props.company.id, study: copyModal.study.id }),
    { name: copyModal.newName.trim() },
    {
      onSuccess: () => { copyModal.show = false; copyModal.loading = false },
      onError: (errors) => {
        copyModal.loading   = false
        copyModal.nameError = errors.name ?? 'Something went wrong. Please try again.'
      },
    }
  )
}

// ── Delete Modal ──────────────────────────────────────────────────────────────
const deleteModal = reactive({ show: false, study: null, confirmation: '', loading: false })

function confirmDelete(study) {
  deleteModal.study        = study
  deleteModal.confirmation = ''
  deleteModal.loading      = false
  deleteModal.show         = true
}

function executeDelete() {
  if (deleteModal.confirmation !== 'DELETE' || deleteModal.loading) return
  deleteModal.loading = true
  router.delete(
    route('company.financial-studies.destroy', { company: props.company.id, study: deleteModal.study.id }),
    {
      onSuccess: () => { deleteModal.show = false; deleteModal.loading = false },
      onError:   () => { deleteModal.loading = false },
    }
  )
}
</script>