<script setup>
import { requestsApi } from '../services/features.js'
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
      <div class="bar clock-panel">
        <strong><small>{{ today.weekday === '7' ? 'Chủ nhật' : 'Thứ '+(+today.weekday+1) }} · {{ today.date.split('-').reverse().join('/') }}</small>{{ time }}</strong>
        <button :disabled="busy" @click="load(data.month, record ? 'check_out' : 'check_in')">{{ record ? 'Check-out' : 'Check-in' }}</button>
      </div>
      <div class="punch-info">
        <div><small>Giờ vào</small><strong>{{ record?.check_in?.slice(11,16) || '—' }}</strong>
          <span v-if="record" :class="record.late_minutes?'delay':'ontime'">{{ record.late_minutes ? 'Muộn '+record.late_minutes+' phút' : 'Đúng giờ' }}</span>
        </div>
        <div><small>Giờ ra</small><strong>{{ record?.check_out?.slice(11,16) || '—' }}</strong></div>
        <div><small>Thời gian làm việc</small><strong>{{ record?.check_out ? hours(record.work_minutes) : '—' }}</strong></div>
      </div>
      <p v-if="!today.working">Ngoài ngày làm việc</p>
      <p v-if="today.leave" class="leave-note">Lịch nghỉ hôm nay · {{ today.note }}</p>
      <p v-if="!record && !today.leave">Chưa check-in</p>
      <p class="shift">Ca {{ data.company.work_start.slice(0,5) }} – {{ data.company.work_end.slice(0,5) }}
        <span v-if="data.company.break_start"> · Nghỉ {{ data.company.break_start.slice(0,5) }} – {{ data.company.break_end.slice(0,5) }}</span>
        · Cho phép muộn {{ data.company.late_grace_minutes }} phút</p>
      <div v-if="compact" class="balance-row">
        <span>Phép năm còn lại <b>{{ data.balance }} ngày</b></span>
        <a v-if="data.pending != null && requestsApi" href="#/employee/requests">{{ data.pending }} đơn chờ duyệt →</a>
      </div>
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
