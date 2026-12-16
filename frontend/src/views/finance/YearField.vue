<script setup lang="ts">
import type { Year } from './ledger'
defineProps<{ years: Year[] }>()
const year = defineModel<number>()
</script>
<template>
  <label
    >Branch and fiscal year
    <select v-model="year" required>
      <option v-for="y in years" :key="y.FiscalYearID" :value="Number(y.FiscalYearID)">
        {{
          y.FiscalYearName.includes(y.BranchName)
            ? y.FiscalYearName
            : y.BranchName + ' · ' + y.FiscalYearName
        }}
        · {{ y.Status }}
      </option>
    </select>
  </label>
</template>
