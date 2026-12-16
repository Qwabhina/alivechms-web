import http from './http'
import type { PaginatedResponse } from '@/types/api'

export interface AuditEntry {
  id: number
  created_at: string
  user_id: number | null
  MbrFirstName: string | null
  MbrFamilyName: string | null
  action: string
  entity_type: string | null
  entity_id: number | null
  ip_address: string | null
}

export const auditService = {
  async list(page: number, limit: number, filters: Record<string, string>) {
    const params = new URLSearchParams({ page: String(page), limit: String(limit) })
    for (const [key, value] of Object.entries(filters)) {
      if (value.trim()) params.set(key, value.trim())
    }
    return (await http.get<PaginatedResponse<AuditEntry>>('audit/search?' + params)).data
  },
}
