import http from './http'
import { isAxiosError } from 'axios'

export type Row = Record<string, string | number | null>
export type Option = { id: number | string; label: string }
export interface Registry {
  rows: Row[]
  fields: Record<string, Record<string, string>>
  options: Record<string, Option[]>
  actions: string[]
  templates?: Row[]
}
export function failure(e: unknown) {
  return isAxiosError(e) && e.response?.data?.message
    ? String(e.response.data.message)
    : 'Unable to complete the request. Please retry.'
}
export async function registry(module: string, event?: number): Promise<Registry> {
  return (await http.get('operations/' + module, { params: { event } })).data.data
}
export async function timeline(id: number): Promise<Row[]> {
  return (await http.get('operations/visitors/timeline/' + id)).data.data
}
export async function change(module: string, action: string, id: number, data: object) {
  return (await http.post('operations/' + module + '/' + action + (id ? '/' + id : ''), data)).data
    .data
}
export async function download(id: number, name: string) {
  const file = await http.get('operations/documents/download/' + id, { responseType: 'blob' })
  const link = document.createElement('a')
  link.href = URL.createObjectURL(file.data)
  link.download = name
  link.click()
  setTimeout(() => URL.revokeObjectURL(link.href), 30000)
}
