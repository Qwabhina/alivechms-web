import http from './http'
import type { ApiResponse } from '@/types/api'

export type Module = 'branches' | 'fiscal_years' | 'reference_data'
export interface Category {
  key: string
  section: string
  label: string
  length: number
  active: boolean
  ordered: boolean
  description: boolean
  option: 'CategoryType' | 'RequiresApproval' | 'IsTaxDeductible' | 'RequiresReference' | null
}
interface Branch {
  BranchID: number
  BranchName: string
  IsActive: number
  BranchCode: string | null
  BranchAddress: string | null
  BranchEmailAddress: string | null
  BranchPhoneNumber: string | null
  TimeZone: string
  MemberCount: number
}
interface Year {
  FiscalYearID: number
  FiscalYearName: string
  BranchID: number
  BranchName: string
  Status: string
  StartDate: string
  EndDate: string
}
interface Reference {
  id: number
  name: string
  active: number
  protected: boolean
  description: string | null
  position: number
  extra: string | number | null
}
export type RecordRow = Branch | Year | Reference
export interface Listing {
  rows: RecordRow[]
  branches?: Pick<Branch, 'BranchID' | 'BranchName' | 'IsActive'>[]
  catalog?: Category[]
  zones?: string[]
}
export const configurationService = {
  async list(path: string) {
    const { data } = await http.get<ApiResponse<Listing>>('configuration/' + path)
    if (!data.data) throw new Error('Missing settings response')
    return data.data
  },
  async save(path: string, id: number, values: object) {
    const base = 'configuration/' + path
    if (id) await http.put(base + '/update/' + id, values)
    else await http.post(base + '/create', values)
  },
  async change(path: string, id: number, action: string) {
    const url = 'configuration/' + path + '/' + action + '/' + id
    if (action === 'delete') await http.delete(url)
    else await http.post(url, {})
  },
}
