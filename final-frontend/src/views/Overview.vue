<script setup>
import { extendedApi, routeAvailable } from '../services/features.js'
import { onMounted, onBeforeUnmount, ref } from 'vue'
import { Users, Building2, CalendarDays, Clock3, ArrowUpRight, Plus, ClipboardCheck, ArrowRight, UserRound, FilePlus2, CalendarCheck } from '@lucide/vue'
import { apiRequest } from '../services/api.js'
import MyAttendance from './MyAttendance.vue'
const { user } = defineProps({user:Object})
const emit = defineEmits(['session-lost'])
const stats = ref([]), days = ref([]), pending = ref([]), error = ref(''), loading = ref(false)
const controller = new AbortController()
onBeforeUnmount(()=>controller.abort())
const get = (path,query={})=>apiRequest('/app/controller/'+path+'.php',{query,signal:controller.signal})
const date = new Intl.DateTimeFormat('vi-VN',{dateStyle:'full',timeZone:'Asia/Ho_Chi_Minh'}).format(new Date())
async function refresh(){
  loading.value=true
  error.value=''
  try {
    if (user.role==='admin') {
      if (!extendedApi) return
      const statuses=['','1','0','2']
      const counts=await Promise.all(statuses.map(status=>get('admin_users',{status}).then(r=>r.pagination.total)))
      stats.value=counts.map((value,i)=>[['Công ty','Hoạt động','Chưa kích hoạt','Bị khóa'][i],value,'#/admin/users'+(i?'?status='+statuses[i]:'')])
      return
    }
    const [staff,grid,leave]=await Promise.all([get('employee'),get('hr_calendar'),get('leave',{status:'1'})])
    const lastLeave = leave.pages>1 ? await get('leave',{status:'1',page:leave.pages}) : leave
    const waiting=(leave.pages-1)*leave.rows.length+lastLeave.rows.length
    const rows = grid.rows.slice()
    for(let page=2;page<=grid.pages;page++) rows.push(...(await get('hr_calendar',{page})).rows)
    const history=(rows[0]?.days || []).filter(d=>d.date<=grid.today && d.working).slice(-7)
    days.value=history.map(d=>{
      const index=Number(d.date.slice(-2))-1
      const records=rows.map(r=>r.days[index]).filter(day=>day.active && day.attendance)
      const late=records.filter(day=>day.attendance.late_minutes>0).length
      return {date:d.date.slice(5).split('-').reverse().join('/'),late,total:records.length}
    })
    const checked=rows.filter(r=>r.days[+grid.today.slice(-2)-1]?.attendance).length
    stats.value=[[extendedApi ? 'Nhân viên đang làm' : 'Nhân viên',staff.pagination.total,'#/hr/employees'],['Chấm công hôm nay',checked,'#/hr/attendances'],['Phòng ban',grid.departments.length,'#/hr/departments'],['Đơn chờ duyệt',waiting,'#/hr/leave']]
    pending.value=leave.rows.slice(0,4).map(r=>({...r,type:leave.types[r.leave_type]}))
  } catch(e) {
    if (controller.signal.aborted) return
    if ([401,403].includes(e.status)) emit('session-lost')
    else error.value=e.message
  } finally { loading.value=false }
}
onMounted(()=>{ if(user.role!=='employee') refresh() })
const icons=[Users,CalendarCheck,Building2,Clock3]
const hrLinks=[['attendance-list','Danh sách công',ClipboardCheck],['attendances','Bảng công tháng',CalendarDays],['leave','Duyệt nghỉ phép',CalendarCheck]]
const employeeLinks=[['attendance','Lịch sử chấm công',CalendarDays],['requests','Đơn của tôi',ClipboardCheck],['profile','Hồ sơ của tôi',UserRound]].filter(([key])=>routeAvailable('#/employee/'+key))
</script>
<template>
  <section class="overview" aria-labelledby="home-title">
    <div class="welcome">
      <div><h1 id="home-title">Xin chào, {{ user.name }}<span class="sr-only"> · {{ user.role==='admin'?'Admin':user.role==='hr'?'HR':'Nhân viên' }}</span></h1>
        <p>{{ date }}<span v-if="user.code"> · {{ user.code }}</span></p></div>
      <a v-if="user.role==='hr' && extendedApi" class="primary" href="#/hr/employee-new"><Plus :size="18"/>Thêm nhân viên</a>
      <a v-else-if="user.role==='employee'" class="primary" href="#/employee/leave"><FilePlus2 :size="18"/>Tạo đơn nghỉ phép</a>
      <a v-else-if="extendedApi" class="primary" href="#/admin/users">Quản lý công ty <ArrowRight :size="17"/></a>
    </div>
    <p v-if="error" role="alert" class="error">{{ error }} <button @click="refresh">Thử lại</button></p>
    <p v-if="loading" role="status">Đang tải số liệu…</p>
    <div v-if="stats.length" class="metrics">
      <a v-for="([label,value,url],i) in stats" :key="label" :href="url">
        <span><component :is="icons[i]" :size="21"/></span><ArrowUpRight :size="17"/>
        <strong>{{ value }}</strong>{{ label }}
      </a>
    </div>
    <div v-if="user.role==='hr' && stats.length" class="overview-grid">
      <article>
        <h2>Tình hình chấm công</h2>
        <div class="chart-key"><span>Đúng giờ</span><span>Đi muộn</span></div>
        <div v-if="days.length" class="chart">
          <div v-for="d in days" :key="d.date" :title="d.date+' · '+(d.total-d.late)+' đúng giờ, '+d.late+' đi muộn'">
            <b>{{ d.total }}</b>
            <div class="bar-fill" :style="{height: 78*d.total/Math.max(1,...days.map(x=>x.total))+'%'}">
              <i :style="{height:100*d.late/(d.total||1)+'%'}"></i>
            </div>
            <small>{{ d.date }}</small>
          </div>
        </div>
        <p v-else>Chưa có ngày làm việc trong tháng.</p>
      </article>
      <article>
        <div class="article-title"><h2>Đơn chờ duyệt</h2><a href="#/hr/leave">Xem tất cả</a></div>
        <a v-for="row in pending" :key="row.id" class="request" href="#/hr/leave">
          <b>{{ row.name.trim().split(' ').at(-1)[0] }}</b>
          <div>{{ row.name }}<small>{{ row.type }} · {{ row.start_date.split('-').reverse().join('/') }}</small></div>
          <ArrowRight :size="16"/>
        </a>
        <p v-if="!pending.length" class="empty"><ClipboardCheck/> Không có đơn chờ duyệt.</p>
      </article>
    </div>
    <MyAttendance v-if="user.role==='employee'" compact class="panel" @session-lost="emit('session-lost')"/>
    <template v-if="user.role!=='admin'">
      <h2 class="quick-title">Truy cập nhanh</h2>
      <div class="shortcuts" :class="{'hr-actions':user.role==='hr'}">
        <a v-for="([key,label,icon]) in user.role==='hr'?hrLinks:employeeLinks" :key="key" :href="'#/'+user.role+'/'+key">
          <component :is="icon" :size="20"/>{{ label }}<ArrowRight :size="17"/>
        </a>
      </div>
    </template>
  </section>
</template>
