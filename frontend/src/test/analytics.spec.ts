import { describe, it, expect, vi } from 'vitest'
import { Workbook } from 'exceljs'
import { workbook, type Report } from '@/services/analytics'
vi.mock('@/services/http', () => ({default:{}}))

describe('Report workbooks', () => {
  it.each(['membership','attendance'] as const)('round trips %s data and filter context',async kind=>{
    const data:Report={
      from:'2025-01-01',to:'2026-12-17',branches:[],genders:[],statuses:[],
      metrics:{Total:40},
      tables:{'Branch comparison':[{Branch:'=Branch',Visits:20}],Empty:[]},
    }
    const xlsx=await workbook(kind,data,'All branches')
    const book=new Workbook()
    await book.xlsx.load(xlsx)
    expect(book.getWorksheet('Summary')?.getCell('B2').value).toBe('All branches')
    expect(book.getWorksheet('Summary')?.getCell('B4').value).toBe(40)
    expect(book.getWorksheet('Branch comparison')?.getCell('A2').value).toBe('=Branch')
    expect(book.getWorksheet('Branch comparison')?.getCell('B2').value).toBe(20)
    expect(book.getWorksheet('Empty')?.getCell('A1').value).toBe('No matching records')
  })
})
