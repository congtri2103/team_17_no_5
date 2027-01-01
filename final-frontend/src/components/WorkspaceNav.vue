<script setup>
import { routeAvailable } from '../services/features.js'
import { computed,ref,watch } from 'vue'
import { LayoutDashboard,Users,Building2,CalendarDays,ListChecks,CalendarCheck,Settings,UserRound,Clock3,FilePlus2,Menu,X,ShieldCheck } from '@lucide/vue'
const props = defineProps({ user:Object, route:String })
const open = ref(false)
watch(()=>props.route,()=>open.value=false)
const entries = {
  hr: [
    ['employees','Nhân viên',Users],['departments','Phòng ban',Building2],
    ['attendances','Bảng công tháng',CalendarDays],['attendance-list','Danh sách công',ListChecks],
    ['leave','Duyệt nghỉ phép',CalendarCheck],['company-config','Cấu hình công ty',Settings]
  ],
  employee:[['attendance','Chấm công',Clock3],['requests','Đơn của tôi',CalendarDays],['leave','Tạo đơn nghỉ phép',FilePlus2]],
  admin:[['users','Tài khoản công ty',Building2]]
}
const home = computed(()=>'#/'+props.user.role)
const links = computed(()=>[['','Tổng quan',LayoutDashboard], ...entries[props.user.role],
  ...(props.user.role==='admin'?[]:[['profile','Hồ sơ của tôi',UserRound]])].filter(([key]) => routeAvailable(home.value + '/' + key)))
function active(key) {
  return props.route.split('?')[0]===home.value+(key?'/'+key:'') || (key==='employees' && props.route.startsWith('#/hr/employee-'))
}
</script>
<template>
  <button class="hamburger" aria-label="Mở menu" :aria-expanded="open" @click="open=!open"><Menu/></button>
  <div v-if="open" class="veil" @click="open=false"></div>
  <aside class="sidebar" :class="{expanded:open}" @keydown.esc="open=false">
    <a class="brand" :href="home" @click="open=false"><span class="mark"><i/><i/><i/></span>HRM <em>17</em></a>
    <button class="close-nav" aria-label="Đóng menu" @click="open=false"><X/></button>
    <nav aria-label="Menu chính">
      <template v-for="([key,label,icon],i) in links" :key="key">
        <small v-if="!i">Không gian làm việc</small>
        <small v-if="key==='attendances'">Chấm công &amp; phép</small>
        <small v-if="key==='company-config' || (key==='profile' && user.role==='employee')">Thiết lập</small>
        <a :href="home+(key?'/'+key:'')" :aria-current="active(key)?'page':undefined" @click="open=false"><component :is="icon" :size="19"/>{{ label }}</a>
      </template>
    </nav>
    <div class="role"><ShieldCheck :size="20"/>{{ {hr:'Quản trị nhân sự',employee:'Nhân viên',admin:'Quản trị hệ thống'}[user.role] }}</div>
  </aside>
</template>
