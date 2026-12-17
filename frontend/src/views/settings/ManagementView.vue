<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { isAxiosError } from 'axios'
import { ChButton, ChCard, ChModal, ChPagination, confirm, useToast } from '@/design-system'
import { useAuthStore } from '@/stores/auth.store'
import { configurationService as api, type Module, type Listing, type RecordRow } from '@/services/configuration.service'

const props = defineProps<{ module: Module }>()
const auth = useAuthStore()
const toast = useToast()
const headings = {
  branches: ['Branches','Manage church locations, contact details and local time zones.','branch'],
  fiscal_years: ['Fiscal Years','Plan reporting periods and manage the active year for each branch.','fiscal year'],
  reference_data: ['Reference Data','Manage the options used in forms across OneChurch.','value'],
} as const
const heading = computed(() => headings[props.module])
const allowed = (action: string) => auth.hasPermission(props.module + '.' + action)
const list = ref('membership_status')
const listing = ref<Listing>({ rows: [] })
const catalog = computed(() => listing.value.catalog ?? [])
const sections = computed(() => [...new Set(catalog.value.map(c => c.section))])
const category = computed(() => catalog.value.find(c => c.key === list.value))
const path = computed(() => props.module === 'reference_data' ? 'reference_data/' + list.value : props.module)
const options = { RequiresApproval: 'Requires approval', IsTaxDeductible: 'Tax deductible', RequiresReference: 'Requires reference' }
const search = ref('')
const branch = ref('')
const status = ref('')
const page = ref(1)
const limit = 15
const busy = ref(false)
const saving = ref(false)
const error = ref('')
const formError = ref('')
const opened = ref(false)
const editing = ref(0)
const entry = ref(blank())
const hasStatus = computed(() => props.module !== 'reference_data' || category.value?.active)
const statuses = computed(() => props.module === 'fiscal_years' ? ['Active','Draft','Closed'] : ['Active','Inactive'])
const idOf = (row: RecordRow) => 'id' in row ? row.id : 'FiscalYearID' in row ? row.FiscalYearID : row.BranchID
const nameOf = (row: RecordRow) => 'name' in row ? row.name : 'FiscalYearID' in row ? row.FiscalYearName : row.BranchName
function statusOf(row: RecordRow) {
  if ('Status' in row) return row.Status
  return ('active' in row ? row.active : row.IsActive) ? 'Active' : 'Inactive'
}
function detail(row: RecordRow) {
  if ('FiscalYearID' in row) return row.StartDate + ' – ' + row.EndDate
  if ('BranchCode' in row) return [row.BranchAddress, row.TimeZone].filter(Boolean).join(' · ')
  const option = category.value?.option
  return [row.description, option === 'CategoryType' ? row.extra : option && row.extra ? options[option] : ''].filter(Boolean).join(' · ')
}
const filtered = computed(() => listing.value.rows.filter(row =>
  (!status.value || statusOf(row) === status.value) &&
  (!branch.value || ('BranchID' in row && String(row.BranchID) === branch.value)) &&
  Object.values(row).join(' ').toLowerCase().includes(search.value.trim().toLowerCase())
))
const visible = computed(() => filtered.value.slice((page.value-1)*limit,page.value*limit))
watch([search,branch,status], () => { page.value = 1 })
let latest = 0
async function reload() {
  const request = ++latest
  busy.value = true
  error.value = ''
  try {
    const data = await api.list(path.value)
    if (request !== latest) return
    listing.value = data
    page.value = Math.min(page.value, Math.max(1,Math.ceil(filtered.value.length / limit)))
  } catch {
    if (request === latest) error.value = 'Unable to load records. Please retry.'
  } finally {
    if (request === latest) busy.value = false
  }
}
watch(path, () => {
  opened.value = false
  search.value = branch.value = status.value = ''
  page.value = 1
  listing.value = { rows: [], catalog: listing.value.catalog }
  reload()
}, { immediate: true })
function blank() {
  return { branch_name:'', branch_code:'', branch_address:'', branch_email:'', branch_phone:'', time_zone:'Africa/Accra',
    name:'', branch_id:'', start_date:'', end_date:'', active:true, description:'', position:0, extra:false as boolean | string }
}
function open(row?: RecordRow) {
  formError.value = ''
  editing.value = row ? idOf(row) : 0
  const form = blank()
  form.branch_id = branch.value
  if (category.value?.option === 'CategoryType') form.extra = 'Expense'
  if (row && 'BranchCode' in row) {
    form.branch_name = row.BranchName
    form.branch_code = row.BranchCode ?? ''
    form.branch_email = row.BranchEmailAddress ?? ''
    form.branch_phone = row.BranchPhoneNumber ?? ''
    form.branch_address = row.BranchAddress ?? ''
    form.time_zone = row.TimeZone || 'UTC'
  } else if (row && 'FiscalYearID' in row) {
    form.name = row.FiscalYearName
    form.branch_id = String(row.BranchID)
    form.start_date = row.StartDate
    form.end_date = row.EndDate
  } else if (row) {
    form.name = row.name
    form.description = row.description ?? ''
    form.active = Boolean(row.active)
    form.position = row.position ?? 0
    form.extra = category.value?.option === 'CategoryType' ? String(row.extra) : Boolean(row.extra)
  }
  entry.value = form
  opened.value = true
}
function reason(e: unknown) {
  return (isAxiosError(e) && e.response?.data?.message) || 'Could not save this change.'
}
async function save() {
  if (saving.value) return
  const target = path.value
  saving.value = true
  formError.value = ''
  try {
    await api.save(target, editing.value, entry.value)
    if (path.value !== target) return
    opened.value = false
    if (!editing.value) {
      search.value = props.module === 'branches' ? entry.value.branch_name : entry.value.name
      status.value = ''
      branch.value = ''
    }
    toast.success('Saved successfully')
    await reload()
  } catch (e) { formError.value = reason(e) }
  finally { saving.value = false }
}
async function change(row: RecordRow, action: string) {
  const target = path.value
  const verb = action.charAt(0).toUpperCase()+action.slice(1)
  const warning = action === 'close' ? ' Closed years cannot be reopened.' : action === 'delete' ? ' This cannot be undone.' : ''
  if (saving.value) return
  if (!await confirm({ title: verb+' '+heading.value[2], message: verb+' “'+nameOf(row)+'”?'+warning, confirmLabel: verb })) return
  if (target !== path.value || saving.value) return
  saving.value = true
  try {
    await api.change(target,idOf(row),action)
    toast.success('Change saved')
    await reload()
  } catch (e) { toast.error(reason(e)) }
  finally { saving.value = false }
}
</script>

<template>
  <section class="management">
    <header>
      <div><h1>{{ heading[0] }}</h1><p>{{ heading[1] }}</p></div>
      <ChButton v-if="allowed('create')" variant="primary" :disabled="busy || saving || !!error" @click="open()">
        Add {{ heading[2] }}
      </ChButton>
    </header>
    <ChCard>
      <div v-if="module === 'reference_data'" class="catalog">
        <label>Reference list
          <select v-model="list" :disabled="saving">
            <optgroup v-for="section in sections" :key="section" :label="section">
              <option v-for="item in catalog.filter(c => c.section === section)" :key="item.key" :value="item.key">{{ item.label }}</option>
            </optgroup>
          </select>
        </label>
        <span>{{ catalog.length }} lists across {{ sections.length }} areas</span>
      </div>
      <div class="toolbar">
        <label>Search<input v-model="search" type="search" placeholder="Search records…" /></label>
        <label v-if="module === 'fiscal_years'">Branch
          <select v-model="branch"><option value="">All branches</option>
            <option v-for="b in listing.branches" :key="b.BranchID" :value="String(b.BranchID)">{{ b.BranchName }}</option>
          </select>
        </label>
        <label v-if="hasStatus">Status<select v-model="status"><option value="">All statuses</option>
          <option v-for="s in statuses" :key="s">{{ s }}</option>
        </select></label>
      </div>
      <p v-if="busy" role="status">Loading records…</p>
      <p v-else-if="error" role="alert">{{ error }} <ChButton @click="reload">Retry</ChButton></p>
      <template v-else>
        <h2>{{ module === 'reference_data' ? category?.label : heading[0] }} · {{ filtered.length }}</h2>
        <p v-if="!visible.length">No matching records.</p>
        <article v-for="row in visible" :key="idOf(row)">
          <div class="info">
            <strong>{{ nameOf(row) }}</strong>
            <small v-if="'BranchCode' in row && row.BranchCode"> · {{ row.BranchCode }}</small>
            <p v-if="detail(row)">{{ detail(row) }}</p>
            <p v-if="'BranchCode' in row">{{ [row.BranchEmailAddress,row.BranchPhoneNumber].filter(Boolean).join(' · ') }}</p>
          </div>
          <span v-if="'FiscalYearID' in row">{{ row.BranchName }}</span>
          <span v-else-if="'MemberCount' in row">{{ row.MemberCount }} members</span>
          <small v-else-if="category?.ordered">Order {{ row.position }}</small>
          <span v-if="hasStatus" class="pill" :class="statusOf(row)">{{ statusOf(row) }}</span>
          <div class="actions">
            <small v-if="'protected' in row && row.protected">System value</small>
            <template v-else>
              <ChButton v-if="allowed('edit') && (!('Status' in row) || row.Status === 'Draft')" variant="outline" size="sm" @click="open(row)">Edit</ChButton>
              <ChButton v-if="'BranchCode' in row && allowed('archive')" variant="ghost" size="sm" @click="change(row,row.IsActive?'archive':'restore')">{{ row.IsActive?'Archive':'Restore' }}</ChButton>
              <ChButton v-if="'Status' in row && row.Status==='Draft' && allowed('activate')" size="sm" @click="change(row,'activate')">Activate</ChButton>
              <ChButton v-if="'Status' in row && row.Status==='Active' && allowed('close')" variant="outline" size="sm" @click="change(row,'close')">Close year</ChButton>
              <ChButton v-if="allowed('delete') && ('id' in row || ('Status' in row && row.Status==='Draft'))" size="sm" variant="ghost" @click="change(row,'delete')">Delete</ChButton>
            </template>
          </div>
        </article>
        <ChPagination :page="page" :page-size="limit" :total="filtered.length" @update:page="page=$event" />
      </template>
    </ChCard>
    <ChModal :open="opened" :title="(editing?'Edit ':'Add ') + heading[2]" @close="!saving && (opened=false)">
      <form @submit.prevent="save">
        <template v-if="module==='branches'">
          <label>Branch name<input v-model.trim="entry.branch_name" required maxlength="200" /></label>
          <label>Branch code<input v-model.trim="entry.branch_code" maxlength="20" /></label>
          <label>Time zone<select v-model="entry.time_zone" required><option v-for="zone in listing.zones" :key="zone">{{ zone }}</option></select></label>
          <label>Address<input v-model.trim="entry.branch_address" /></label>
          <label>Email<input type="email" v-model.trim="entry.branch_email" maxlength="150" /></label>
          <label>Phone<input type="tel" v-model.trim="entry.branch_phone" maxlength="20" /></label>
        </template>
        <template v-else-if="module==='fiscal_years'">
          <p>Save a draft first. Only one fiscal year can be active per branch.</p>
          <label>Branch<select v-model="entry.branch_id" required>
            <option value="" disabled>Select a branch</option>
            <option v-for="b in listing.branches?.filter(b => b.IsActive)" :key="b.BranchID" :value="String(b.BranchID)">{{ b.BranchName }}</option>
          </select></label>
          <label>Fiscal year name<input v-model.trim="entry.name" maxlength="100" required /></label>
          <label>Start date<input v-model="entry.start_date" type="date" required /></label>
          <label>End date<input v-model="entry.end_date" type="date" :min="entry.start_date" required /></label>
        </template>
        <template v-else-if="category">
          <strong>{{ category.label }}</strong>
          <label>Name<input v-model.trim="entry.name" :maxlength="category.length" required /></label>
          <label v-if="category.description">Description<textarea v-model.trim="entry.description" rows="3"></textarea></label>
          <label v-if="category.ordered">Display order<input v-model.number="entry.position" type="number" min="0" :max="list==='payment_method'?127:99999" required /></label>
          <label v-if="category.option==='CategoryType'">Budget type<select v-model="entry.extra"><option>Expense</option><option>Income</option></select></label>
          <label v-else-if="category.option" class="check"><input v-model="entry.extra" type="checkbox" />{{ options[category.option] }}</label>
          <label v-if="category.active" class="check"><input v-model="entry.active" type="checkbox" />Active</label>
        </template>
        <p v-if="formError" role="alert">{{ formError }}</p>
        <div class="actions">
          <ChButton type="button" variant="ghost" :disabled="saving" @click="opened=false">Cancel</ChButton>
          <ChButton type="submit" variant="primary" :loading="saving">{{ module==='fiscal_years'?'Save draft':'Save' }}</ChButton>
        </div>
      </form>
    </ChModal>
  </section>
</template>

<style scoped>
.management, form { display:grid; gap:1rem; grid-template-columns:minmax(0,1fr); }
header, .toolbar, article, .catalog, .actions, .check { display:flex; align-items:center; gap:1rem; flex-wrap:wrap; }
header { justify-content:space-between; }
h1 { font-size:1.5rem; margin:0 0 .25rem; }
h2 { font-size:1rem; margin:1.35rem 0 .6rem; }
p, small, .catalog span { color:var(--ch-color-text-muted); margin:0; }
.catalog { margin-bottom:1rem; }
.catalog label { flex:0 1 21rem; }
.toolbar label:first-child { flex:2 1 15rem; }
.toolbar label { flex:1 1 10rem; }
label { display:grid; gap:.4rem; min-width:0; font-weight:600; font-size:.85rem; }
input:not([type=checkbox]),select,textarea {
  background:var(--ch-color-surface); color:var(--ch-color-text);
  border:1px solid var(--ch-color-border); border-radius:.55rem; padding:.65rem;
  width:100%; min-width:0; font:inherit; font-weight:400; box-sizing:border-box;
}
article { border-top:1px solid var(--ch-color-border); padding:1rem 0; }
.info { flex:1 1 15rem; min-width:0; overflow-wrap:anywhere; }
.info p { font-size:.84rem; margin-top:.2rem; }
.actions { justify-content:flex-end; gap:.45rem; }
.pill { background:var(--ch-color-border); border-radius:1rem; padding:.25rem .7rem; font-size:.8rem; }
.Active { color:var(--ch-color-text); background:color-mix(in srgb, var(--ch-color-success) 18%, transparent); }
.Draft { color:var(--ch-color-text); background:color-mix(in srgb, var(--ch-color-primary) 16%, transparent); }
[role=alert] { color:var(--ch-color-danger); }
@media(max-width:600px) {
  article, .toolbar { gap:.65rem; }
  .info, .toolbar label { flex-basis:100%; }
  .actions { width:100%; justify-content:flex-start; }
  input:not([type=checkbox]),select { font-size:1rem; }
}
</style>
