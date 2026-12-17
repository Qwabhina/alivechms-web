import { ref, computed, watch, onMounted } from 'vue'
import { isAxiosError } from 'axios'
import { useRoute } from 'vue-router'
import http from '@/services/http'
import { useToast } from '@/design-system'
import { useAuthStore } from '@/stores/auth.store'

export interface Year {
  FiscalYearID: number
  FiscalYearName: string
  BranchName: string
  Status: string
  StartDate: string
  EndDate: string
}
export interface Choice {
  id: number
  label: string
}
export interface ExpenseRow {
  ProofFile?: string
  ExpenseID: number
  ExpenseTitle: string
  ExpenseDate: string
  ExpenseAmount: string
  ExpenseStatus: string
  CategoryName: string
  CategoryID: number
  ExpensePurpose: string
  RequesterName: string
  BranchName: string
  FiscalYearName: string
  FiscalYearID: number
  ApproverName: string
  ApprovalRemarks: string
  ApprovedAt: string
}
export const money = (n: number | string) =>
  new Intl.NumberFormat('en-GH', { style: 'currency', currency: 'GHS' }).format(Number(n))
export const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000)
  .toISOString()
  .slice(0, 10)
export async function read<T>(path: string, params: object = {}): Promise<T> {
  return (await http.get(path, { params })).data.data
}
export function failure(e: unknown) {
  return isAxiosError(e) && e.response?.data?.message
    ? String(e.response.data.message)
    : 'Unable to complete this request. Please retry.'
}
export function useLedger(module: string, create = false) {
  const route = useRoute()
  const auth = useAuthStore()
  const toast = useToast()
  const year = ref(0),
    years = ref<Year[]>([]),
    categories = ref<Choice[]>([])
  const period = computed(() => years.value.find((y) => Number(y.FiscalYearID) === year.value))
  const active = computed(() => period.value?.Status === 'Active')
  const error = ref(''),
    saving = ref(false),
    busy = ref(true),
    page = ref(1),
    total = ref(0)
  const can = (key: string) => auth.hasPermission(key)
  const limit = 15
  async function setup() {
    busy.value = true
    error.value = ''
    try {
      const opts = await read<{ years: Year[]; categories: Choice[] }>(
        module + '/options',
        create ? { mode: 'create' } : {},
      )
      years.value = opts.years.filter((y) => !create || y.Status === 'Active')
      categories.value = opts.categories
      year.value = Number(
        years.value.find((y) => Number(y.FiscalYearID) === Number(route.query.year))
          ?.FiscalYearID ??
          years.value[0]?.FiscalYearID ??
          0,
      )
      if (!year.value) error.value = 'No available fiscal year.'
    } catch (e) {
      error.value = failure(e)
    } finally {
      busy.value = false
    }
  }
  onMounted(setup)
  let serial = 0
  function list<T>(
    filters: () => object,
    apply: (rows: T[], stats: Record<string, number>) => void,
    stats = false,
  ) {
    async function load() {
      if (!year.value) return
      const request = ++serial
      busy.value = true
      error.value = ''
      try {
        const params = { fiscal_year_id: year.value, page: page.value, limit, ...filters() }
        const [response, summary] = await Promise.all([
          http.get(module + '/all', { params }),
          stats
            ? read<Record<string, number>>(module + '/stats', { fiscal_year_id: year.value })
            : Promise.resolve({}),
        ])
        if (request !== serial) return
        total.value = Number(response.data.pagination.total)
        apply(response.data.data, summary)
      } catch (e) {
        if (request === serial) error.value = failure(e)
      } finally {
        if (request === serial) busy.value = false
      }
    }
    watch([year, filters], () => {
      if (page.value !== 1) page.value = 1
      else void load()
    })
    watch(page, load)
    return load
  }
  async function write(
    method: string,
    path: string,
    data: object,
    done: () => void | Promise<void>,
  ) {
    if (saving.value) return
    saving.value = true
    try {
      await http.request({ method, url: module + '/' + path, data })
      toast.success('Saved successfully.')
      await done()
    } catch (e) {
      toast.error(failure(e))
    } finally {
      saving.value = false
    }
  }
  return {
    year,
    years,
    period,
    active,
    can,
    categories,
    busy,
    error,
    saving,
    page,
    total,
    limit,
    list,
    write,
    setup,
  }
}
