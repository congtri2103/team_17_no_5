import test from 'node:test'
import assert from 'node:assert/strict'
import ExcelJS from 'exceljs'
import { attendanceExcel } from '../src/services/attendanceExcel.js'

for (const [month,count] of [['2026-02',28],['2028-02',29],['2026-04',30],['2026-12',31]]) {
  test('Excel đủ các trang và đúng số ngày '+month, async ()=>{
    const days = Array.from({ length:count },(_,i)=>({
      date:month+'-'+String(i+1).padStart(2,'0'),weekday:String(i%7+1),working:i%7<5,
      symbol:['✓','½P','M','MS','V'][i] || ''
    }))
    const bytes = await attendanceExcel(async page=>({
      pages:2,month,departments:[{id:11,name:'Phòng Phát triển'}],
      rows:[{ code:'NV00'+page,name:page===1?'Phạm Thị Minh':'=1+1',department_id:11,days,
        total:{worked:19.5,late:2,early:1,paid:0.5,unpaid:0,absent:1} }]
    }),'TechViet')
    const book = await new ExcelJS.Workbook().xlsx.load(bytes)
    const summary=book.getWorksheet('Tổng hợp'), detail=book.getWorksheet('Chi tiết')
    assert.equal(summary.getCell('B5').value,'Phạm Thị Minh')
    assert.equal(summary.getCell('C5').value,'Phòng Phát triển')
    assert.equal(summary.getCell('B6').value,'=1+1')
    assert.equal(summary.getCell('D5').value,19.5)
    assert.equal(summary.getCell('D7').result,39)
    assert.equal(summary.getCell('G7').formula,'SUBTOTAL(109,G5:G6)')
    assert.equal(detail.views[0].xSplit,3)
    assert.equal(detail.views[0].ySplit,4)
    assert.equal(detail.getCell(4,count+3).value.slice(0,2),String(count))
    assert.equal(detail.getCell(5,count+4).value,19.5)
    assert.equal(detail.getCell('E5').value,'½P')
    assert.notEqual(detail.getCell('D5').fill.fgColor.argb,detail.getCell('H5').fill.fgColor.argb)
  })
}
test('không xuất bảng khi không có nhân viên',async ()=>{
  await assert.rejects(attendanceExcel(async()=>({rows:[]})),/Không có nhân viên/)
})
