<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { apiRequest } from '../services/api.js'
defineProps({ compact: Boolean })
const emit = defineEmits(['session-lost'])
const data = ref(null), error = ref(''), busy = ref(false), clock = ref(0)
const today = computed(() => data.value?.today)
const record = computed(() => today.value?.attendance)
const time = computed(() => new Date(clock.value).toLocaleTimeString('vi-VN', {timeZone:'Asia/Ho_Chi_Minh', hour12:false}))
const hours = n => Math.floor(n/60)+' giờ '+n%60+' phút'
let timer, offset = 0
async function load(month, action) {
  if (busy.value) return
  const replace = Boolean(record.value?.check_out)
  if (action && replace && !confirm('Cập nhật giờ ra thành '+time.value.slice(0,5)+'?')) return
  busy.value = true
  error.value = ''
  try {
    const result = await apiRequest('/app/controller/attendance.php', {
      query: {view:'mine', month}, ...(action ? {method:'POST', body:{action, replace}} : {})
    })
    data.value = result
    clock.value = Date.parse(result.server_time)
    offset = clock.value - Date.now()
  } catch (e) {
    if ([401,403].includes(e.status)) emit('session-lost')
    error.value = e.message
  } finally { busy.value = false }
}
onMounted(() => {
  load()
  timer = setInterval(() => {
    clock.value = Date.now() + offset
    const date = new Date(clock.value + 7*3600000).toISOString().slice(0,10)
    if (today.value && !error.value && date !== today.value.date) load()
  },1000)
})
onUnmounted(() => clearInterval(timer))
</script>
<template>
  <section class="work">
    <div class="bar">
      <h2>Chấm công</h2>
      <a :href="compact ? '#/employee/attendance' : '#/employee'">{{ compact ? 'Lịch sử chấm công' : 'Trang chủ' }}</a>
    </div>
    <p role="alert" v-if="error">{{ error }} <button @click="load()">Tải lại</button></p>
    <template v-if="data">
      <div class="bar">
        <strong>{{ today.weekday === '7' ? 'CN' : 'T'+(+today.weekday+1) }} · {{ today.date }} · {{ time }}</strong>
        <button :disabled="busy" @click="load(data.month, record ? 'check_out' : 'check_in')">{{ record ? 'Check-out' : 'Check-in' }}</button>
      </div>
      <p v-if="!today.working">Ngoài ngày làm việc</p>
      <p v-if="today.leave">Đang nghỉ phép · {{ today.note }}</p>
      <p v-if="record">Đã check-in lúc {{ record.check_in.slice(11,16) }} · {{ record.late_minutes ? 'Muộn '+record.late_minutes+' phút' : 'Đúng giờ' }}
        <span v-if="record.check_out"> · Đã check-out lúc {{ record.check_out.slice(11,16) }} · Làm {{ hours(record.work_minutes) }}</span>
      </p>
      <p v-else-if="!today.leave">Chưa check-in</p>
      <p>Ca {{ data.company.work_start.slice(0,5) }} – {{ data.company.work_end.slice(0,5) }}
        <span v-if="data.company.break_start"> · Nghỉ {{ data.company.break_start.slice(0,5) }} – {{ data.company.break_end.slice(0,5) }}</span>
        · Cho phép muộn {{ data.company.late_grace_minutes }} phút</p>
      <p v-if="compact">Còn {{ data.balance }} ngày phép năm</p>
      <template v-else>
        <label>Tháng <input type="month" :value="data.month" :max="today.date.slice(0,7)" :disabled="busy" @change="load($event.target.value)"></label>
        <div class="stats">
          <span>Ngày công <b>{{ data.total.worked }}</b></span><span>Muộn <b>{{ data.total.late }} lần · {{ data.total.minutes }} phút</b></span>
          <span>Sớm <b>{{ data.total.early }} lần</b></span><span>Nghỉ <b>{{ data.total.paid + data.total.unpaid }} ngày</b></span><span>Phép còn <b>{{ data.balance }} ngày</b></span>
        </div>
        <div class="scroll"><table>
          <thead><tr><th>Ngày</th><th>Thứ</th><th>Vào</th><th>Ra</th><th>Giờ làm</th><th>Muộn (phút)</th><th>Sớm (phút)</th><th>Công</th><th>Ghi chú</th></tr></thead>
          <tbody><tr v-for="d in data.days.filter(d=>d.date<=today.date)" :key="d.date" :class="{off:!d.working}">
            <td>{{ d.date }}</td><td>{{ d.weekday==='7'?'CN':+d.weekday+1 }}</td>
            <td>{{ d.attendance?.check_in.slice(11,16) }}</td><td>{{ d.attendance?.check_out?.slice(11,16) }}</td>
            <td>{{ d.attendance?.check_out ? hours(d.attendance.work_minutes) : '' }}</td>
            <td>{{ d.attendance?.late_minutes }}</td><td>{{ d.attendance?.early_minutes }}</td><td>{{ d.symbol }}</td><td>{{ d.note }}</td>
          </tr></tbody>
        </table></div>
      </template>
    </template>
  </section>
</template>
<style scoped>
.bar,.stats{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.stats span{background:#edf5fa;padding:12px;border-radius:8px;flex:auto}
.stats{margin:16px 0}
.scroll{overflow:auto}
table{border-collapse:collapse;width:100%;white-space:nowrap}
td,th{padding:10px;border-bottom:1px solid #dae4ec;text-align:left}
.off{color:#697684;background:#f4f6f8}
[role=alert]{color:#a22620}
</style>
