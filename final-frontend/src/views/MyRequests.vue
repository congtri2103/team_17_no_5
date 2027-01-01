<script setup>
import { ref, onMounted } from 'vue'
import { apiRequest } from '../services/api.js'
const emit = defineEmits(['session-lost'])
const history = ref(null), year = ref(''), error = ref(''), notice = ref(''), busy = ref(false)
const endpoint = '/app/controller/leave.php'
async function load(row) {
  if (busy.value || (row && !confirm('Hủy đơn nghỉ từ ' + row.start_date + ' đến ' + row.end_date + '?'))) return
  busy.value = true
  error.value = notice.value = ''
  try {
    if (row) {
      const result = await apiRequest(endpoint, { method:'POST', body:{ action:'cancel', id:row.id } })
      notice.value = result.mail_sent === false ? 'Đã hủy đơn nhưng chưa gửi được email cho HR.' : 'Đã hủy đơn.'
    }
    history.value = await apiRequest(endpoint, { query:{ view:'history', year:year.value || undefined } })
    year.value = history.value.year
  } catch (e) {
    history.value = null
    error.value = e.message
    if ([401,403].includes(e.status)) emit('session-lost')
  } finally { busy.value = false }
}
onMounted(() => load())
</script>
<template>
  <section class="panel">
    <a href="#/employee">← Trang chủ</a>
    <h1>Đơn của tôi</h1>
    <form @submit.prevent="load()">
      <label>Năm <input v-model="year" type="number" required min="1000" max="9999" :disabled="busy"></label>
      <button :disabled="busy">Xem</button>
      <a href="#/employee/leave">Tạo đơn nghỉ phép</a>
    </form>
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <p v-if="notice" class="success" role="status">{{ notice }}</p>
    <template v-if="history">
      <div class="summary"><div v-for="(days,key) in history.summary" :key="key">{{ key }} <strong>{{ days }}</strong></div></div>
      <p v-if="!history.rows.length">Chưa có đơn nghỉ trong năm {{ history.year }}.</p>
      <div v-else style="overflow:auto"><table>
        <thead><tr><th>Ngày gửi</th><th>Loại nghỉ</th><th>Thời gian</th><th>Số ngày</th><th>Lý do</th><th>Trạng thái</th><th>Người duyệt</th><th>Thao tác</th></tr></thead>
        <tbody><tr v-for="r in history.rows" :key="r.id">
          <td>{{ r.created }}</td><td>{{ history.types[r.leave_type] }}</td>
          <td>{{ r.start_date }} – {{ r.end_date }}<br>{{ history.sessions[r.half_day] }}</td>
          <td>{{ r.days }}</td><td>{{ r.reason }}</td>
          <td>{{ history.statuses[r.status] }}<br>{{ r.reject_reason }}</td>
          <td>{{ r.reviewer || '—' }}<br>{{ r.approved_at }}</td>
          <td><button v-if="r.status===1 || (r.status===2 && r.start_date>history.today)" :disabled="busy" @click="load(r)">Hủy</button></td>
        </tr></tbody>
      </table></div>
    </template>
  </section>
</template>
<style scoped>
form,.summary{display:flex;gap:12px;align-items:center;flex-wrap:wrap}
input{padding:10px;font:inherit}
.summary{margin:24px 0}
.summary div{padding:16px;background:#edf6ff;border-radius:8px;flex:1}
strong{display:block;font-size:24px;margin-top:8px}
table{border-collapse:collapse;min-width:860px;width:100%}
td,th{text-align:left;padding:10px;border-bottom:1px solid #d5e6f3;max-width:220px;overflow-wrap:anywhere}
</style>
