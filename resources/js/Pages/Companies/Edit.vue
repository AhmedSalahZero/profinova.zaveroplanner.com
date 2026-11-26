<template>
  <Head :title="`Edit ${company.name} — FinVero NBFS`" />
  <ZaveroLayout legacy>
    <div class="min-h-screen fv-bg text-white">

      <!-- ══ PAGE HEADER ══════════════════════════════════════════════════════ -->
      <div class="fv-header-bg border-b fv-border">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
          <div class="flex items-center gap-4">
            <Link :href="route('companies.index')" class="fv-back-btn">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
              </svg>
            </Link>
            <div class="min-w-0">
              <p class="text-xs font-semibold text-blue-400 uppercase tracking-widest mb-0.5">
                Companies · Edit
              </p>
              <h1 class="text-2xl font-bold fv-text-primary truncate">{{ company.name }}</h1>
            </div>
          </div>
        </div>
      </div>

      <!-- ══ FORM ══════════════════════════════════════════════════════════════ -->
      <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <CompanyForm
          :form="form"
          :errors="form.errors"
          :parents="parents"
          :product-types="productTypes"
          :feature-options="featureOptions"
          :processing="form.processing"
          submit-label="Save Changes"
          @submit="submit"
        />
      </div>

    </div>
  </ZaveroLayout>
</template>

<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import CompanyForm from './CompanyForm.vue'

const props = defineProps({
  company:        Object,
  parents:        Array,
  productTypes:   Array,
  featureOptions: Array,
})

function toDateInputValue(value) {
  if (!value) return ''
  return String(value).slice(0, 10)
}

// For legacy companies where enabled_features is null, default to all features enabled
const allFeatureKeys = (props.featureOptions ?? []).map(f => f.value)

const form = useForm({
  name:               props.company.name               ?? '',
  trade_name:         props.company.trade_name         ?? '',
  legal_structure:    props.company.legal_structure    ?? '',
  product_types:      props.company.product_types      ?? [],
  enabled_features:   props.company.enabled_features   ?? allFeatureKeys,
  fiscal_year_start:  props.company.fiscal_year_start  ?? null,
  currency:           props.company.currency           ?? 'EGP',
  country:            props.company.country            ?? '',
  city:               props.company.city               ?? '',
  phone:              props.company.phone              ?? '',
  email:              props.company.email              ?? '',
  website:            props.company.website            ?? '',
  established_year:   props.company.established_year   ?? null,
  parent_id:          props.company.parent_id          ?? null,
  notes:              props.company.notes              ?? '',
  is_active:          props.company.is_active          ?? true,
  subscription_start_date: toDateInputValue(props.company.subscription_start_date),
  subscription_duration_months: props.company.subscription_duration_months ?? null,
  subscription_end_date: toDateInputValue(props.company.subscription_end_date),
})

function submit() {
  form.put(route('companies.update', props.company.id))
}
</script>

<style scoped>
.fv-bg         { background-color: var(--bg); }
.fv-header-bg  { background-color: var(--surface-2); }
.fv-border     { border-color: var(--line); }
.fv-text-primary { color: var(--ink); }

.fv-back-btn {
  width: 2.25rem;
  height: 2.25rem;
  display: flex;
  align-items: center;
  justify-content: center;
  background-color: var(--surface-2);
  border: 1px solid var(--line);
  border-radius: 0.5rem;
  color: var(--mute);
  transition: all 0.15s ease;
  flex-shrink: 0;
  text-decoration: none;
}
.fv-back-btn:hover { border-color: #3B82F6; color: var(--blue-ink); }
</style>