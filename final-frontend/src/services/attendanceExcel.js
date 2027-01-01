import ExcelJS from 'exceljs'

const navy = '16334F', teal = '08766D', white = 'FFFFFF'
const metrics = [
  ['worked','Ngày công'], ['late','Muộn (lần)'], ['early','Sớm (lần)'],
  ['paid','Có lương (ngày)'], ['unpaid','Không lương (ngày)'], ['absent','Vắng (ngày)']
]
const legend = [
  ['✓','Đủ công','E0F5EC','08674D'], ['•','Đang làm','D7ECFF','1059A1'],
  ['M','Đi muộn','FFF1CC','844600'], ['S','Về sớm','FFF1CC','844600'],
  ['MS','Muộn và về sớm','FFE2C4','903E07'], ['T','Thiếu giờ ra','FDE7E9','A22236'],
  ['P','Nghỉ có lương','EDE7FF','603BB1'], ['½P','Nghỉ có lương nửa ngày','EDE7FF','603BB1'],
  ['KL','Nghỉ không lương','F6E3F4','842A79'], ['½P/KL','Nửa ngày phép, nửa ngày KL','F6E3F4','842A79'],
  ['V','Vắng mặt','FCDCE1','A22236'], ['','Ngày nghỉ theo lịch','E5EAF0','53667D']
]
const colors = new Map(legend.map(([symbol,,bg,fg]) => [symbol,[bg,fg]]))
const rgb = hex => ({ argb: 'FF'+hex })
function put(sheet, row, col, value, bg, fg=navy, bold=false, left=false, size=10) {
  const cell = sheet.getCell(row,col)
  cell.value = value
  cell.fill = { type:'pattern', pattern:'solid', fgColor:rgb(bg) }
  cell.font = { name:'Calibri', size, bold, color:rgb(fg) }
  cell.alignment = { vertical:'middle', horizontal:left?'left':'center', indent:left?1:0, wrapText:true }
  return cell
}

export async function attendanceExcel(fetchPage, company) {
  const book = new ExcelJS.Workbook()
  const first = await fetchPage(1)
  if (!first.rows.length) throw new Error('Không có nhân viên phù hợp để xuất Excel.')
  const departments = new Map(first.departments.map(d => [d.id,d.name]))
  const days = first.rows[0].days
  const period = first.month.split('-').reverse().join('/')
  const sheets = [false,true].map(detail => {
    const offset = detail ? days.length : 0
    const end = 9 + offset
    const sheet = book.addWorksheet(detail?'Chi tiết':'Tổng hợp', {
      views:[{ state:'frozen', xSplit:detail?3:0, ySplit:4, showGridLines:false, zoomScale:detail?85:95 }],
      properties:{ tabColor:rgb(detail?teal:navy) },
      pageSetup:{ orientation:'landscape', paperSize:detail?8:9, fitToPage:true, fitToWidth:1, fitToHeight:0,
        printTitlesRow:'1:4', margins:{left:0.25,right:0.25,top:0.45,bottom:0.45,header:0.2,footer:0.2} }
    })
    sheet.headerFooter.oddFooter = '&LHRM   /   '+period+'&RTrang &P / &N'
    function band(row, from, to, text, bg, size=10, left=false) {
      sheet.mergeCells(row,from,row,to)
      put(sheet,row,from,text,bg,white,true,left,size)
    }
    const widths = [15,30,31,...Array(offset).fill(5.4),...Array(6).fill(detail?10:14)]
    widths.forEach((w,i) => { sheet.getColumn(i+1).width=w })
    band(1,1,3,'BẢNG CHẤM CÔNG   /   '+period,navy,15,true)
    band(1,4,end,detail?'CHI TIẾT THEO NGÀY':'TỔNG HỢP THEO NHÂN VIÊN',navy,12,true)
    band(2,1,end,company || 'Quản lý nhân sự', '345675',11,true)
    band(3,1,3,'NHÂN VIÊN',navy)
    if (detail) band(3,4,3+offset,'LỊCH CHẤM CÔNG',teal)
    band(3,4+offset,6+offset,'CHẤM CÔNG',teal)
    band(3,7+offset,end,'NGHỈ VÀ VẮNG','535286')
    const headers = ['Mã NV','Họ và tên','Phòng ban',...metrics.map(m=>m[1])]
    if (detail) headers.splice(3,0,...days.map(d => d.date.slice(-2)+'\n'+(+d.weekday===7?'CN':'T'+(+d.weekday+1))))
    headers.forEach((label,i) => {
      const off = detail && i>=3 && i<3+offset && !days[i-3].working
      put(sheet,4,i+1,label,off?'CCD6E2':'E6EFF8',navy,true,i===1 || i===2)
    })
    ;[33,24,21,38].forEach((height,i)=>{ sheet.getRow(i+1).height=height })
    return {sheet,detail,offset,end}
  })

  let row = 4
  const totals = metrics.map(()=>0)
  for (let page=1;page<=first.pages;page++) {
    const data = page===1 ? first : await fetchPage(page)
    for (const person of data.rows) {
      row++
      const bg = row%2 ? white : 'F2F7FB'
      const identity = [person.code,person.name,departments.get(person.department_id) || '—']
      metrics.forEach(([key],i)=>{ totals[i]+=person.total[key] })
      for (const {sheet,detail,offset} of sheets) {
        sheet.getRow(row).height = Math.max(24, ...identity.map(s=>Math.ceil(s.length/23)*16))
        identity.forEach((v,i)=>put(sheet,row,i+1,v,bg,navy,i===1,i!==0))
        if (detail) person.days.forEach((day,i)=>{
          const [fill,ink] = day.symbol || !day.working ? colors.get(day.symbol) || [bg,navy] : [bg,navy]
          put(sheet,row,4+i,day.symbol,fill,ink,true,false,day.symbol.length>3?8:10)
        })
        metrics.forEach(([key],i)=>{
          const n = person.total[key]
          const ink = key==='worked'?teal : n && key==='absent'?'A22236':navy
          put(sheet,row,4+offset+i,n,key==='worked'?'DDF3EF':bg,ink,key==='worked')
        })
      }
    }
  }
  for (const {sheet,detail,offset,end} of sheets) {
    if (!detail) sheet.autoFilter = { from:'A4', to:'I'+row }
    sheet.mergeCells(row+1,1,row+1,3)
    put(sheet,row+1,1,'TỔNG CỘNG   ·   '+(row-4)+' nhân viên',navy,white,true,true)
    sheet.getRow(row+1).height=27
    if (detail) {
      sheet.mergeCells(row+1,4,row+1,offset+3)
      put(sheet,row+1,4,'',navy)
    }
    totals.forEach((result,i)=>{
      const col = offset+4+i
      const letter = sheet.getColumn(col).letter
      put(sheet,row+1,col,{formula:'SUBTOTAL(109,'+letter+'5:'+letter+row+')',result},teal,white,true)
    })
    if (detail) {
      legend.forEach(([symbol,label,fill,ink],i)=>{
        const r = row+3+Math.floor(i/3)
        const col = [1,4,14][i%3]
        const last = [3,13,24][i%3]
        sheet.mergeCells(r,col,r,last)
        put(sheet,r,col,(symbol || 'Ô xám')+'   ·   '+label,fill,ink,true,true)
        sheet.getRow(r).height=22
      })
    }
    sheet.pageSetup.printArea='A1:'+sheet.getColumn(end).letter+(row+(detail?6:1))
  }
  return book.xlsx.writeBuffer()
}
