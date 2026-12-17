<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { isAxiosError } from 'axios'
import { ChCard, ChButton, useToast } from '@/design-system'
import { definitions, getReport, workbook, type Kind, type Report } from '@/services/analytics'

const props = defineProps<{ kind: Kind }>()
const membership = computed(() => props.kind === 'membership')
const title = computed(() => (membership.value ? 'Membership Report' : 'Attendance Report'))
const toast = useToast()
const today = new Date().toISOString().slice(0, 10)
const blank = () => ({ from: '', to: '', branch: '', status: '', age: '', gender: '' })
const filters = ref(blank())
const report = ref<Report>()
const scope = ref('')
const busy = ref(false),
  exporting = ref(false),
  error = ref('')
const changed = ref(false)
let serial = 0
watch(
  filters,
  () => {
    changed.value = true
  },
  { deep: true, flush: 'sync' },
)
async function load(reset = false) {
  const request = ++serial
  if (reset) filters.value = blank()
  const f = { ...filters.value }
  busy.value = true
  error.value = ''
  try {
    const data = await getReport(
      props.kind,
      Object.fromEntries(Object.entries(f).filter(([, v]) => v)),
    )
    if (request !== serial) return
    report.value = data
    filters.value = { ...f, from: data.from, to: data.to }
    scope.value = [
      data.branches.find((b) => String(b.id) === f.branch)?.label || 'All branches',
      data.statuses.find((s) => String(s.id) === f.status)?.label || 'All membership statuses',
      f.gender || 'All genders',
      f.age || 'All ages',
    ].join(' · ')
    changed.value = false
  } catch (e) {
    if (request === serial)
      error.value = (isAxiosError(e) && e.response?.data?.message) || 'Unable to load this report.'
  } finally {
    if (request === serial) busy.value = false
  }
}
watch(
  () => props.kind,
  () => {
    report.value = undefined
    void load(true)
  },
  { immediate: true },
)
const comparison = computed(() => report.value?.tables['Branch comparison'] ?? [])
const measure = computed(() => (membership.value ? 'Members' : 'Visits'))
const peak = computed(() => Math.max(1, ...comparison.value.map((r) => Number(r[measure.value]))))
const ready = computed(() => !!report.value && !busy.value && !error.value && !changed.value)
function print() {
  window.print()
}
async function download() {
  if (!report.value || !ready.value) return
  exporting.value = true
  const name = props.kind + '-' + report.value.from + '-' + report.value.to + '.xlsx'
  try {
    const buffer = await workbook(props.kind, report.value, scope.value)
    const link = document.createElement('a')
    link.href = URL.createObjectURL(
      new Blob([buffer], {
        type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
      }),
    )
    link.download = name
    link.click()
    setTimeout(() => URL.revokeObjectURL(link.href), 30000)
  } catch {
    toast.error('Excel export failed. Please retry.')
  } finally {
    exporting.value = false
  }
}
</script>
<template>
  <section class="analytics">
    <header>
      <h1>{{ title }}</h1>
      <div class="actions">
        <ChButton variant="outline" :disabled="!ready" @click="print">Print</ChButton>
        <ChButton :disabled="!ready || exporting" @click="download">{{
          exporting ? 'Preparing…' : 'Export Excel'
        }}</ChButton>
      </div>
    </header>
    <div class="filters">
      <ChCard>
        <form @submit.prevent="load()">
          <fieldset :disabled="busy">
            <label>From<input v-model="filters.from" required type="date" :max="today" /></label>
            <label
              >Through<input
                v-model="filters.to"
                type="date"
                required
                :max="today"
                :min="filters.from"
            /></label>
            <label
              >Branch<select v-model="filters.branch">
                <option value="">All branches</option>
                <option v-for="b in report?.branches" :key="b.id" :value="String(b.id)">
                  {{ b.label }}
                </option>
              </select></label
            >
            <label
              >Membership status<select v-model="filters.status">
                <option value="">All statuses</option>
                <option v-for="s in report?.statuses" :key="s.id" :value="String(s.id)">
                  {{ s.label }}
                </option>
              </select></label
            >
            <label
              >Gender<select v-model="filters.gender">
                <option value="">All genders</option>
                <option v-for="g in report?.genders" :key="g">{{ g }}</option>
              </select></label
            >
            <label
              >Age at end date<select v-model="filters.age">
                <option value="">All ages</option>
                <option v-for="a in ['Under 18', '18–34', '35–59', '60+']" :key="a">{{ a }}</option>
              </select></label
            >
          </fieldset>
          <footer>
            <small>Dates are inclusive. Status and branch assignments use current records.</small>
            <div class="actions">
              <ChButton variant="ghost" :disabled="busy" @click="load(true)">Reset</ChButton
              ><ChButton type="submit" :disabled="busy">Apply filters</ChButton>
            </div>
          </footer>
        </form>
      </ChCard>
    </div>
    <p v-if="busy" role="status">Preparing report…</p>
    <p v-else-if="error" role="alert">{{ error }} <ChButton @click="load()">Retry</ChButton></p>
    <p v-else-if="changed" role="status">Apply your filters to update the report.</p>
    <template v-else-if="report">
      <div>
        <strong>{{ report.from }} – {{ report.to }}</strong>
        <p>{{ scope }}</p>
      </div>
      <div class="metrics">
        <div v-for="(value, label) in report.metrics" :key="label">
          <small>{{ label }}</small
          ><strong>{{ value }}</strong>
        </div>
      </div>
      <p class="note">{{ definitions[kind] }}</p>
      <ChCard v-if="!comparison.length"
        >No matching records. Try a wider period or reset the filters.</ChCard
      >
      <template v-else>
        <ChCard v-for="(rows, name) in report.tables" :key="name">
          <h2>{{ name }}</h2>
          <div v-if="name === 'Branch comparison' && rows.length > 1" class="chart">
            <div v-for="(r, i) in rows" :key="i" class="bar">
              <span>{{ r.Branch }}</span>
              <div><i :style="{ width: (100 * Number(r[measure])) / peak + '%' }" /></div>
              <b>{{ r[measure] }} {{ measure.toLowerCase() }}</b>
            </div>
          </div>
          <p v-if="!rows.length">No registrations in this period.</p>
          <div v-else class="scroll">
            <table :aria-label="String(name)">
              <thead>
                <tr>
                  <th v-for="key in Object.keys(rows[0]!)" :key="key" scope="col">{{ key }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, i) in rows" :key="i">
                  <td v-for="(value, k) in row" :key="k">{{ value }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </ChCard>
      </template>
    </template>
  </section>
</template>
<style scoped>
.analytics {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1rem;
  font-variant-numeric: tabular-nums;
}
header,
footer,
.actions {
  display: flex;
  align-items: center;
  gap: 0.65rem;
  flex-wrap: wrap;
  justify-content: space-between;
}
h1,
h2,
p {
  margin: 0;
}
h1 {
  font-size: 1.5rem;
}
h2 {
  font-size: 1.05rem;
  margin-bottom: 1rem;
}
fieldset,
.metrics {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr));
  gap: 0.8rem;
  min-width: 0;
  border: none;
  margin: 0;
  padding: 0;
}
label {
  display: grid;
  gap: 0.45rem;
  font-size: 0.85rem;
  font-weight: 600;
  min-width: 0;
}
input,
select {
  width: 100%;
  min-width: 0;
  box-sizing: border-box;
  border: 1px solid var(--ch-color-border);
  background: var(--ch-color-surface);
  color: inherit;
  border-radius: 0.55rem;
  padding: 0.6rem;
  font: inherit;
  font-weight: 400;
}
footer {
  margin-top: 1rem;
}
small,
p {
  color: var(--ch-color-text-muted);
  line-height: 1.5;
}
.metrics div {
  border: 1px solid var(--ch-color-border);
  background: var(--ch-color-surface);
  border-radius: 0.85rem;
  padding: 1rem;
}
.metrics strong {
  display: block;
  font-size: 1.55rem;
  margin-top: 0.4rem;
}
.note {
  font-size: 0.88rem;
  border-left: 3px solid var(--ch-color-primary);
  padding-left: 0.9rem;
}
.scroll {
  overflow: auto;
}
table {
  width: 100%;
  border-collapse: collapse;
}
th,
td {
  text-align: left;
  border-bottom: 1px solid var(--ch-color-border);
  padding: 0.75rem;
  font-size: 0.88rem;
}
th {
  background: color-mix(in srgb, var(--ch-color-primary) 7%, transparent);
}
.bar {
  display: grid;
  grid-template-columns: minmax(6rem, 1fr) 3fr auto;
  align-items: center;
  gap: 1rem;
  margin: 0.8rem 0;
  font-size: 0.85rem;
}
.bar div,
.bar i {
  height: 0.65rem;
  border-radius: 1rem;
  background: var(--ch-color-border);
  display: block;
}
.bar i {
  background: var(--ch-color-primary);
}
.chart {
  margin-bottom: 1.5rem;
}
[role='alert'] {
  color: var(--ch-color-danger);
}
@media print {
  :global(.app-layout .ch-sidebar),
  :global(.app-layout .ch-topbar),
  .actions,
  .filters {
    display: none !important;
  }
  :global(.app-layout .app-main) {
    margin: 0 !important;
    width: 100% !important;
  }
  :global(.app-layout .app-content),
  .scroll {
    overflow: visible !important;
  }
  .analytics {
    display: block;
    color: black;
  }
  .analytics > * {
    margin-bottom: 0.8rem;
  }
  tr,
  .metrics,
  .bar {
    break-inside: avoid;
  }
  th,
  td {
    font-size: 9pt;
    padding: 0.3rem;
  }
}
</style>
