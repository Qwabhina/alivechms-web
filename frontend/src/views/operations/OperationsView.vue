<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ChCard, ChButton, ChPagination, ChModal, useToast, confirm } from '@/design-system'
import { useAuthStore } from '@/stores/auth.store'
import {
  registry,
  change,
  download,
  timeline,
  failure,
  type Row,
  type Registry,
} from '@/services/operations'

const pages = {
  visitors: [
    'Visitors & Follow-up',
    'Record visits, assign a contact and track follow-up dates.',
    'Add visitor',
    'VisitorID',
    'FirstName LastName',
    'BranchName PhoneNumber EmailAddress VisitCount LastVisitDate NextFollowUpDate',
  ],
  milestones: [
    'Milestones',
    'Track milestones in each member’s history.',
    'Record milestone',
    'MilestoneID',
    'MemberName',
    'TypeName MilestoneDate Location BranchName',
  ],
  volunteers: [
    'Volunteers',
    'Manage volunteer qualifications here. Assign people to individual events from the event page.',
    'Add qualification',
    'MemberVolunteerRoleID',
    'MemberName',
    'RoleName BranchName StartDate EndDate',
  ],
  assignments: [
    'Event volunteers',
    'Choose a member whose qualification covers this event date.',
    'Assign volunteer',
    'AssignmentID',
    'MemberName',
    'RoleName BranchName',
  ],
  assets: [
    'Assets',
    'Track inventory, custodians, condition and retirement.',
    'Register asset',
    'AssetID',
    'AssetName',
    'BranchName SerialNumber Location ConditionName CurrentValue',
  ],
  maintenance: [
    'Maintenance',
    'Review service history, costs and upcoming work.',
    'Log service',
    'MaintenanceID',
    'AssetName',
    'MaintenanceType MaintenanceDate Cost NextMaintenanceDate BranchName',
  ],
  sermons: [
    'Sermons',
    'Organize sermon notes, scripture and recordings.',
    'Add sermon',
    'SermonID',
    'Title',
    'Speaker SermonDate BibleText',
  ],
  documents: [
    'Documents',
    'Keep files private, share with your branch or make available church-wide to authorized readers.',
    'Upload document',
    'DocumentID',
    'DocumentName',
    'CategoryName OriginalName BranchName UploadedAt',
  ],
  messages: [
    'Messages',
    'Compose drafts and simulate delivery to active members. Simulations never contact recipients.',
    'New draft',
    'CommID',
    'Title',
    'ChannelName TargetType TotalRecipients CreatedAt',
  ],
  templates: [
    'Templates',
    'Create reusable email, SMS and in-app message text.',
    'New template',
    'TemplateID',
    'TemplateName',
    'TemplateType Subject UpdatedAt',
  ],
  history: [
    'Delivery History',
    'Review individual delivery records. Simulations do not contact recipients.',
    '',
    'DeliveryID',
    'Title',
    'MemberName ChannelName CreatedAt ErrorMessage',
  ],
} as const
const props = defineProps<{ module: keyof typeof pages; event?: number }>()
const heading = computed(() => pages[props.module])
const auth = useAuthStore()
const toast = useToast()
const result = ref<Registry>()
const busy = ref(false),
  saving = ref(false),
  error = ref(''),
  problem = ref('')
const search = ref(''),
  branch = ref(''),
  status = ref(''),
  page = ref(1)
const today = new Date().toISOString().slice(0, 10)
const active = ref<Row>({}),
  entry = ref<Row>({}),
  mode = ref(''),
  history = ref<Row[]>([])
const file = ref<File>(),
  template = ref(''),
  memberSearch = ref('')
const can = (action: string) => result.value?.actions.includes(action)
const key = (row: Row) => Number(row[heading.value[3]])
const title = (row: Row) =>
  heading.value[4]
    .split(' ')
    .map((k) => row[k])
    .join(' ')
const labels: Record<string, string> = {
  MbrID: 'Member',
  MbrGender: 'Gender',
  MshipTypeID: 'Membership type',
  ConvertedToMemberID: 'Existing member',
  AssignedFollowUpPerson: 'Follow-up owner',
  AssetConditionID: 'Condition',
  AssetStatusID: 'Status',
  NextFollowUpDate: 'Next follow-up',
  VisitCount: 'Visits',
  TargetMemberID: 'Recipient',
  TemplateType: 'Channel',
  NextMaintenanceDate: 'Next service',
  TotalRecipients: 'Recipients',
  AudioURL: 'Audio URL',
  VideoURL: 'Video URL',
  TranscriptURL: 'Transcript URL',
  BranchID: 'Branch',
  Cost: 'Cost (GHS)',
  AcquisitionValue: 'Acquisition value (GHS)',
  CurrentValue: 'Current value (GHS)',
}
const label = (k: string) => labels[k] ?? k.replace(/ID$/, '').replace(/([a-z])([A-Z])/g, '$1 $2')
const summarize = (r: Row) =>
  heading.value[5]
    .split(' ')
    .filter((k) => r[k] != null && r[k] !== '')
    .map((k) =>
      [
        'VisitCount',
        'TotalRecipients',
        'Cost',
        'NextMaintenanceDate',
        'NextFollowUpDate',
        'CurrentValue',
      ].includes(k)
        ? label(k) + ' ' + r[k]
        : r[k],
    )
    .join(' · ')
function state(r: Row) {
  if (props.module === 'visitors') {
    if (r.ConvertedToMemberID) return 'Converted'
    if (r.NextFollowUpDate) return String(r.NextFollowUpDate) <= today ? 'Due' : 'Scheduled'
    return Number(r.ContactCount) ? 'Contacted' : 'New'
  }
  if (props.module === 'maintenance')
    return !r.NextMaintenanceDate
      ? 'Logged'
      : String(r.NextMaintenanceDate) <= today
        ? 'Due'
        : 'Scheduled'
  return String(
    r.Status ??
      r.StatusName ??
      r.Visibility ??
      r.CategoryName ??
      r.TemplateType ??
      r.TypeName ??
      '',
  )
}
const raw = computed(() => result.value?.rows ?? [])
const branches = computed(() => [
  ...new Set(raw.value.map((r) => String(r.BranchName ?? '')).filter(Boolean)),
])
const statuses = computed(() => [...new Set(raw.value.map(state).filter(Boolean))])
const rows = computed(() =>
  raw.value.filter(
    (r) =>
      (!branch.value || r.BranchName === branch.value) &&
      (!status.value || state(r) === status.value) &&
      Object.values(r).join(' ').toLowerCase().includes(search.value.trim().toLowerCase()),
  ),
)
watch([search, branch, status], () => (page.value = 1))
let request = 0
async function load() {
  const seq = ++request
  busy.value = true
  error.value = ''
  try {
    const data = await registry(props.module, props.event)
    if (seq === request) {
      result.value = data
      page.value = Math.min(page.value, Math.max(1, Math.ceil(rows.value.length / 15)))
    }
  } catch (e) {
    if (seq === request) error.value = failure(e)
  } finally {
    if (seq === request) busy.value = false
  }
}
watch(
  () => [props.module, props.event],
  () => {
    mode.value = search.value = branch.value = status.value = ''
    result.value = undefined
    page.value = 1
    void load()
  },
  { immediate: true },
)
const formKey = computed(() =>
  ['visit', 'follow', 'convert'].includes(mode.value) ? mode.value : props.module,
)
const fields = computed(() => result.value?.fields[formKey.value] ?? {})
const choices = (key: string) => result.value?.options[key] ?? []
const kind = (spec: string) => spec.replace('!', '')
function visible(k: string) {
  if (k.startsWith('Target') && k !== 'TargetType')
    return k === 'Target' + entry.value.TargetType + 'ID'
  if (mode.value === 'convert') {
    if (k === 'ConvertedToMemberID') return auth.hasPermission('members.view')
    return !entry.value.ConvertedToMemberID && auth.hasPermission('members.create')
  }
  return true
}
function options(spec: string) {
  const list = choices(kind(spec))
  if (kind(spec) !== 'members' || !memberSearch.value) return list
  return list.filter((o) => o.label.toLowerCase().includes(memberSearch.value.toLowerCase()))
}
function display(k: string, v: Row[string] | undefined) {
  const spec = result.value?.fields[props.module]?.[k]
  return spec ? (choices(kind(spec)).find((o) => String(o.id) === String(v))?.label ?? v) : v
}
const facts = computed(() =>
  Object.entries(active.value).filter(
    ([k, v]) =>
      v != null &&
      v !== '' &&
      ![
        'CanManage',
        'Deleted',
        'IsActive',
        'FileURL',
        'Variables',
        'AssignedBy',
        'RecordedBy',
        'CreatedBy',
        'SentBy',
        'UploadedBy',
      ].includes(k) &&
      (!k.endsWith('ID') ||
        !!result.value?.fields[props.module]?.[k] ||
        k === 'ConvertedToMemberID' ||
        k === heading.value[3]),
  ),
)
const verbs: Record<string, string> = {
  edit: 'Edit',
  visit: 'Record visit',
  follow: 'Log follow-up',
  convert: 'Convert to member',
  archive: 'Archive',
  end: 'End qualification',
  simulate: 'Simulate delivery',
  send: 'Queue live delivery',
}
const modalTitle = computed(() =>
  mode.value === 'create'
    ? heading.value[2]
    : mode.value === 'details'
      ? title(active.value)
      : (verbs[mode.value] ?? ''),
)
async function open(action: string, row: Row = {}) {
  active.value = row
  entry.value = {}
  problem.value = ''
  memberSearch.value = template.value = ''
  file.value = undefined
  history.value = []
  mode.value = action
  for (const [k, s] of Object.entries(fields.value)) {
    entry.value[k] = action === 'edit' ? (row[k] ?? '') : s === 'date!' ? today : ''
  }
  if (action === 'create') {
    if (props.module === 'documents') entry.value.Visibility = 'Private'
    if (props.module === 'assignments') entry.value.Status = 'Assigned'
    if (props.module === 'messages') entry.value.TargetType = 'Member'
  }
  if (action === 'details' && props.module === 'visitors') {
    const id = key(row)
    try {
      const items = await timeline(id)
      if (key(active.value) === id) history.value = items
    } catch (e) {
      problem.value = failure(e)
    }
  }
}
function applyTemplate() {
  const item = result.value?.templates?.find((t) => String(t.TemplateID) === template.value)
  if (!item) return
  entry.value.Title = item.Subject || item.TemplateName || ''
  entry.value.Message = item.MessageBody ?? ''
  entry.value.ChannelID = choices('channels').find((c) => c.label === item.TemplateType)?.id ?? ''
}
async function save() {
  if (saving.value) return
  const action = mode.value
  const id = key(active.value) || 0
  const data = { ...entry.value }
  if (props.event) data.EventID = props.event
  if (
    action === 'convert' &&
    !(await confirm({
      title: 'Confirm conversion',
      message: entry.value.ConvertedToMemberID
        ? 'Link this visitor to the selected member?'
        : 'Create a new active member from this visitor?',
      confirmLabel: 'Convert',
    }))
  )
    return
  saving.value = true
  problem.value = ''
  try {
    if (file.value) {
      const body = new FormData()
      for (const [k, v] of Object.entries(data)) body.append(k, String(v ?? ''))
      body.append('file', file.value)
      await change(props.module, action, id, body)
    } else await change(props.module, action, id, data)
    mode.value = ''
    toast.success('Saved successfully.')
    await load()
  } catch (e) {
    problem.value = failure(e)
  } finally {
    saving.value = false
  }
}
async function command(action: string, row: Row) {
  const target = props.module
  if (action === 'download') {
    try {
      await download(key(row), String(row.OriginalName))
    } catch (e) {
      toast.error(failure(e))
    }
    return
  }
  if (
    !(await confirm({
      title: verbs[action] + '?',
      message:
        title(row) +
        (action === 'send'
          ? ' · Send via ' +
            row.ChannelName +
            ' to ' +
            (row.TargetType === 'All'
              ? 'all active members'
              : display('Target' + row.TargetType + 'ID', row['Target' + row.TargetType + 'ID'])) +
            '? This queues actual delivery.'
          : action === 'simulate'
            ? ' · Only simulation records will be created. No email or SMS will be sent.'
            : ''),
      confirmLabel: verbs[action],
    }))
  )
    return
  if (saving.value || target !== props.module) return
  saving.value = true
  try {
    await change(target, action, key(row), {})
    mode.value = ''
    toast.success(action === 'simulate' ? 'Simulation recorded.' : 'Change saved.')
    await load()
  } catch (e) {
    toast.error(failure(e))
  } finally {
    saving.value = false
  }
}
function editable(row: Row) {
  return (
    row.CanManage !== 0 &&
    !row.ConvertedToMemberID &&
    (props.module !== 'messages' || row.StatusName === 'Draft') &&
    (props.module !== 'volunteers' || !!Number(row.IsActive))
  )
}
</script>
<template>
  <section class="workspace">
    <header>
      <div class="info">
        <h1>{{ heading[0] }}</h1>
        <p>{{ heading[1] }}</p>
      </div>
      <ChButton v-if="can('create')" :disabled="busy || saving" @click="open('create')">{{
        heading[2]
      }}</ChButton>
    </header>
    <ChCard>
      <div class="tools">
        <label
          >Search<input
            v-model="search"
            type="search"
            :placeholder="'Search ' + heading[0].toLowerCase()"
        /></label>
        <label v-if="branches.length"
          >Branch<select v-model="branch">
            <option value="">All branches</option>
            <option v-for="b in branches" :key="b">{{ b }}</option>
          </select></label
        >
        <label v-if="statuses.length || status"
          >Filter<select v-model="status">
            <option value="">All records</option>
            <option v-for="s in statuses" :key="s">{{ s }}</option>
          </select></label
        >
        <ChButton variant="ghost" @click="search = branch = status = ''">Reset</ChButton>
      </div>
      <p v-if="busy" role="status">Loading…</p>
      <p v-else-if="error" role="alert">{{ error }} <ChButton @click="load">Retry</ChButton></p>
      <template v-else>
        <p v-if="!rows.length">
          {{ raw.length ? 'No matches. Try resetting the filters.' : 'No records yet.' }}
        </p>
        <p v-else>{{ rows.length }} {{ rows.length === 1 ? 'record' : 'records' }}</p>
        <article v-for="r in rows.slice((page - 1) * 15, page * 15)" :key="key(r)">
          <div class="info">
            <strong>{{ title(r) }}</strong>
            <p>{{ summarize(r) }}</p>
          </div>
          <span v-if="state(r)" class="tag" :class="{ due: state(r) === 'Due' }">{{
            state(r)
          }}</span>
          <div class="actions">
            <ChButton variant="outline" size="sm" @click="open('details', r)">{{
              module === 'visitors' ? 'History' : 'Details'
            }}</ChButton>
            <template v-if="editable(r)">
              <ChButton
                v-for="action in ['visit', 'follow', 'edit'].filter((a) => can(a))"
                :key="action"
                variant="outline"
                size="sm"
                @click="open(action, r)"
                >{{ verbs[action] }}</ChButton
              >
              <ChButton
                v-if="can('send')"
                variant="danger"
                size="sm"
                :disabled="saving"
                @click="command('send', r)"
                >Queue live delivery</ChButton
              >
              <ChButton
                v-if="can('simulate')"
                size="sm"
                :disabled="saving"
                @click="command('simulate', r)"
                >Simulate delivery</ChButton
              >
            </template>
            <ChButton v-if="can('download')" size="sm" @click="command('download', r)"
              >Download</ChButton
            >
          </div>
        </article>
        <ChPagination
          v-if="rows.length > 15"
          :page="page"
          :page-size="15"
          :total="rows.length"
          @update:page="page = $event"
        />
      </template>
    </ChCard>
    <ChModal :open="!!mode" :title="modalTitle" @close="!saving && (mode = '')">
      <template v-if="mode === 'details'">
        <dl>
          <template v-for="[k, v] in facts" :key="k">
            <dt>{{ label(k) }}</dt>
            <dd>
              <a
                v-if="k.endsWith('URL') && /^https?:\/\//i.test(String(v))"
                :href="String(v)"
                target="_blank"
                rel="noopener noreferrer"
                >{{ v }}</a
              >
              <template v-else>{{ display(k, v) }}</template>
            </dd>
          </template>
        </dl>
        <template v-if="module === 'visitors'">
          <h2>Visits and follow-ups</h2>
          <article v-for="(item, i) in history" :key="i">
            <div class="info">
              <strong>{{ item.day }} · {{ item.kind }}</strong>
              <p>{{ item.detail }}</p>
              <p>{{ item.Notes }}</p>
            </div>
          </article>
        </template>
        <div class="actions">
          <ChButton
            v-if="
              can('convert') &&
              !active.ConvertedToMemberID &&
              (auth.hasPermission('members.create') || auth.hasPermission('members.view'))
            "
            @click="open('convert', active)"
            >Convert to member</ChButton
          >
          <ChButton
            v-if="can('end') && Number(active.IsActive)"
            variant="outline"
            :disabled="saving"
            @click="command('end', active)"
            >End qualification</ChButton
          >
          <ChButton
            v-if="can('archive') && active.CanManage !== 0"
            variant="danger"
            :disabled="saving"
            @click="command('archive', active)"
            >Archive</ChButton
          >
        </div>
      </template>
      <form v-else-if="mode" @submit.prevent="save">
        <p v-if="mode === 'convert'" class="note">
          Link a member from the same branch. To register a new member, leave the existing member
          blank and select a gender and membership type.
        </p>
        <p v-if="module === 'documents'" class="note">
          Branch visibility uses the uploader’s home branch. Every reader needs document access.
        </p>
        <label v-if="module === 'documents' && mode === 'create'"
          >File · PDF, PNG, JPEG or TXT up to 5 MB<input
            type="file"
            accept=".pdf,.txt,.png,.jpg,.jpeg"
            required
            @change="file = ($event.target as HTMLInputElement).files?.[0]"
        /></label>
        <label v-if="module === 'messages' && result?.templates?.length"
          >Use a template<select v-model="template" @change="applyTemplate">
            <option value="">Choose a template</option>
            <option
              v-for="t in result.templates"
              :key="String(t.TemplateID)"
              :value="String(t.TemplateID)"
            >
              {{ t.TemplateName }}
            </option>
          </select></label
        >
        <template v-for="(spec, k) in fields" :key="k">
          <template v-if="visible(String(k))">
            <label v-if="kind(spec) === 'members'"
              >Find a member<input
                type="search"
                v-model="memberSearch"
                placeholder="Filter by name or member number"
            /></label>
            <label
              >{{ label(String(k)) }}{{ spec.endsWith('!') ? ' *' : '' }}
              <select
                v-if="result?.options[kind(spec)]"
                v-model="entry[k]"
                :required="spec.endsWith('!')"
                :disabled="module === 'visitors' && mode === 'edit' && k === 'BranchID'"
              >
                <option value="">Choose…</option>
                <option v-for="o in options(spec)" :key="o.id" :value="o.id">{{ o.label }}</option>
              </select>
              <textarea
                v-else-if="kind(spec) === 'memo'"
                v-model="entry[k]"
                rows="4"
                maxlength="6000"
                :required="spec.endsWith('!')"
              />
              <input
                v-else
                v-model="entry[k]"
                :type="
                  kind(spec) === 'money'
                    ? 'number'
                    : ['date', 'url', 'email'].includes(kind(spec))
                      ? kind(spec)
                      : 'text'
                "
                :maxlength="Number(kind(spec)) || undefined"
                :step="kind(spec) === 'money' ? '0.01' : undefined"
                :min="kind(spec) === 'money' ? 0 : undefined"
                :required="spec.endsWith('!')"
                :disabled="mode === 'edit' && k === 'FirstVisitDate'"
              />
            </label>
          </template>
        </template>
        <ChButton type="submit" :loading="saving">{{
          module === 'messages' ? 'Save draft' : mode === 'convert' ? 'Convert to member' : 'Save'
        }}</ChButton>
      </form>
      <p v-if="problem" role="alert">{{ problem }}</p>
    </ChModal>
  </section>
</template>
<style scoped src="./operations.css"></style>
