<template>
  <Head title="New Company — FinVero NBFS" />
  <AuthenticatedLayout>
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
            <div>
              <p class="text-xs font-semibold text-blue-400 uppercase tracking-widest mb-0.5">
                Companies · New
              </p>
              <h1 class="text-2xl font-bold fv-text-primary">Create Company</h1>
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
          submit-label="Create Company"
          @submit="submit"
        />
      </div>

    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import CompanyForm from './CompanyForm.vue'

const props = defineProps({
  parents:        Array,
  productTypes:   Array,
  featureOptions: Array,
})

// Default: all features enabled on creation
const allFeatureKeys = (props.featureOptions ?? []).map(f => f.value)

const form = useForm({
  name:               '',
  trade_name:         '',
  legal_structure:    '',
  product_types:      [],
  enabled_features:   allFeatureKeys,
  fiscal_year_start:  null,
  currency:           'EGP',
  country:            'Egypt',
  city:               '',
  phone:              '',
  email:              '',
  website:            '',
  established_year:   null,
  parent_id:          null,
  notes:              '',
  is_active:          true,
  subscription_start_date: '',
  subscription_duration_months: null,
  subscription_end_date: '',
})

function submit() {
  form.post(route('companies.store'))
}
</script>

<style scoped>
.fv-bg         { background-color: #0B1120; }
.fv-header-bg  { background-color: #0d1426; }
.fv-border     { border-color: #1e2d45; }
.fv-text-primary { color: #f1f5f9; }

.fv-back-btn {
  width: 2.25rem;
  height: 2.25rem;
  display: flex;
  align-items: center;
  justify-content: center;
  background-color: #101827;
  border: 1px solid #1e2d45;
  border-radius: 0.5rem;
  color: #64748b;
  transition: all 0.15s ease;
  flex-shrink: 0;
  text-decoration: none;
}
.fv-back-btn:hover { border-color: #3B82F6; color: #93c5fd; }
</style>