<template>
  <Head :title="tx('Edit {name}', { name: company.name })" />
  <ZaveroLayout accent="blue">
    <div class="pagehead">
      <div>
        <Link :href="route('companies.index')" class="small cf-back">{{ tx('← Companies') }}</Link>
        <p class="eyebrow">{{ tx('Companies · Edit') }}</p>
        <h2>{{ company.name }}</h2>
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
        :submit-label="tx('Save Changes')"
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
