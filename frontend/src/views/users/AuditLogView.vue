<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { ChPageHeader, ChCard, ChButton, ChInput, ChTable, ChPagination } from '@/design-system'
import { auditService, type AuditEntry } from '@/services/audit.service'

const empty = () => ({ user_id: '', action: '', entity_type: '', entity_id: '', start_date: '', end_date: '' })
const filters = ref(empty())
let applied = empty()
const rows = ref<AuditEntry[]>([])
const page = ref(1)
const total = ref(0)
const limit = 25
const loading = ref(false)
const error = ref('')
let request = 0

async function load(next = 1) {
  const id = ++request
  loading.value = true
  error.value = ''
  try {
    const result = await auditService.list(next, limit, applied)
    if (id !== request) return
    rows.value = result.data
    total.value = result.pagination.total
    page.value = next
  } catch {
    if (id === request) error.value = 'Unable to load audit logs. Check the filters and try again.'
  } finally {
    if (id === request) loading.value = false
  }
}
function search(criteria = filters.value) {
  filters.value = { ...criteria }
  applied = { ...criteria }
  load()
}
onMounted(() => load())
</script>

<template>
  <section class="audit">
    <ChPageHeader title="Audit Logs" subtitle="Review account activity and administrative changes across the system." />
    <ChCard>
      <form @submit.prevent="search()">
        <label>Action<ChInput v-model="filters.action" placeholder="LOGIN_SUCCESS" /></label>
        <label>Account ID<ChInput v-model="filters.user_id" placeholder="All accounts" /></label>
        <label>Entity type<ChInput v-model="filters.entity_type" placeholder="Role, User…" /></label>
        <label>Entity ID<ChInput v-model="filters.entity_id" placeholder="All records" /></label>
        <label>From<ChInput v-model="filters.start_date" type="date" /></label>
        <label>Through<ChInput v-model="filters.end_date" type="date" /></label>
        <div class="actions">
          <ChButton type="submit" variant="primary" :disabled="loading">Apply filters</ChButton>
          <ChButton type="button" variant="ghost" @click="search(empty())">Clear</ChButton>
        </div>
      </form>
    </ChCard>
    <ChCard>
      <p v-if="error" role="alert">{{ error }}</p>
      <template v-else>
        <h2>Activity history <small v-if="!loading">({{ total }})</small></h2>
        <ChTable row-key="id" :loading="loading" :rows="rows" :columns="[
          { key: 'created_at', label: 'Date and time' },
          { key: 'user_id', label: 'Account', type: 'slot' },
          { key: 'action', label: 'Action' },
          { key: 'entity_type', label: 'Record', type: 'slot' },
          { key: 'ip_address', label: 'IP address' },
        ]">
          <template #cell-user_id="{ row }">
            <button class="history-link" v-if="row.user_id" @click="search({ ...empty(), user_id: String(row.user_id) })">
              {{ row.MbrFirstName }} {{ row.MbrFamilyName }} #{{ row.user_id }}
            </button>
            <span v-else>System</span>
          </template>
          <template #cell-entity_type="{ row }">
            <button class="history-link" v-if="row.entity_type && row.entity_id" @click="search({ ...empty(), entity_type: row.entity_type, entity_id: String(row.entity_id) })">
              {{ row.entity_type }} #{{ row.entity_id }}
            </button>
            <span v-else>{{ row.entity_type || '—' }}</span>
          </template>
          <template #empty>No activity matches these filters.</template>
        </ChTable>
        <ChPagination :page="page" :total="total" :page-size="limit" @update:page="load" />
      </template>
    </ChCard>
  </section>
</template>

<style scoped>
.audit { display: grid; gap: 1.25rem; grid-template-columns: minmax(0, 1fr); }
form { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr)); }
label { display: grid; gap: .4rem; font-weight: 600; }
.actions { align-self: end; display: flex; gap: .5rem; }
h2 { font-size: 1rem; margin-bottom: 1rem; }
.history-link { border: 0; background: none; color: var(--ch-color-primary); text-decoration: underline; cursor: pointer; padding: 0; }
</style>
