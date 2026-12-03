<template>
  <Head :title="tx('New Company')" />
  <ZaveroLayout accent="blue">
    <div class="pagehead">
      <div>
        <Link :href="route('companies.index')" class="small cf-back">{{ tx('← Companies') }}</Link>
        <p class="eyebrow">{{ tx('Companies · New') }}</p>
        <h2>{{ tx('Create Company') }}</h2>
      </div>
    </div>

    <div class="cf-wrap">
      <CompanyForm
        :form="form"
        :errors="form.errors"
        :parents="parents"
        :product-types="productTypes"
        :feature-options="featureOptions"
        :processing="form.processing"
        :submit-label="tx('Create Company')"
        @submit="submit"
      />
    </div>
  </ZaveroLayout>
</template>

<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3'
import ZaveroLayout from '@/Layouts/ZaveroLayout.vue'
import CompanyForm from './CompanyForm.vue'
import { tx } from '@/i18n/tx'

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
.cf-back {
  display: inline-block;
  margin-bottom: 2px;
  color: var(--mute);
}

.cf-back:hover {
  color: var(--ink);
}

.cf-wrap {
  max-width: 820px;
}
</style>
