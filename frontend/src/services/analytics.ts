import http from './http'

export type Kind = 'membership' | 'attendance'
export type Row = Record<string, string | number>
export interface Report {
  from: string
  to: string
  branches: { id: number; label: string }[]
  statuses: { id: number; label: string }[]
  genders: string[]
  metrics: Row
  tables: Record<string, Row[]>
}

export const definitions = {
  membership:
    'Counts include non-deleted members registered by the end date. Growth divides registrations in the period by earlier registrations. The earlier cohort percentage shows how many of those earlier registrants are active today. Historical membership status is unavailable. A dash means there was no earlier cohort.',
  attendance:
    'Visits include Present and Late once per member per event. Repeat attendees visited at least two events. Absences are explicit marks. Events without matching marks and future events are excluded. Branch refers to the event location. A person visiting two branches counts once overall.',
}

export async function getReport(kind: Kind, params: Record<string, string> = {}): Promise<Report> {
  return (await http.get('reports/' + kind, { params })).data.data
}

export async function workbook(kind: Kind, report: Report, scope: string) {
  const ExcelJS = await import('exceljs')
  const book = new ExcelJS.Workbook()
  const summary = book.addWorksheet('Summary')
  summary.columns = [{ width: 34 }, { width: 74 }]
  summary.addRow([
    kind === 'membership' ? 'Membership report' : 'Attendance report',
    report.from + ' – ' + report.to,
  ])
  summary.addRow(['Filters', scope])
  summary.addRow(['Counting rules', definitions[kind]])
  summary.getRow(2).height = 45
  summary.getRow(3).height = 112
  summary.addRows(Object.entries(report.metrics))
  for (const [name, rows] of Object.entries(report.tables)) {
    const sheet = book.addWorksheet(name, { views: [{ state: 'frozen', ySplit: 1 }] })
    if (!rows.length) {
      sheet.addRow(['No matching records'])
      continue
    }
    const keys = Object.keys(rows[0]!)
    sheet.columns = keys.map((key) => ({
      header: key,
      key,
      width: key === 'Event' ? 46 : key === 'Branch' ? 30 : 20,
    }))
    sheet.addRows(rows)
    sheet.autoFilter = { from: { row: 1, column: 1 }, to: { row: 1, column: keys.length } }
  }
  for (const sheet of book.worksheets) {
    sheet.eachRow((row) =>
      row.eachCell((cell) => {
        cell.alignment = { vertical: 'middle', wrapText: true }
      }),
    )
    sheet.getRow(1).height = 26
    sheet.getRow(1).eachCell((cell) => {
      cell.font = { bold: true, color: { argb: 'FFFFFFFF' } }
      cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF38468F' } }
    })
  }
  return book.xlsx.writeBuffer()
}
