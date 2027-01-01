<script setup>
import { ref, onMounted, nextTick } from 'vue'
import { apiRequest } from '../services/api.js'

const emit = defineEmits(['session-lost'])
const history = ref(null)
const years = ref([])
const year = ref(null)
const error = ref('')
const busy = ref(false)
const dialog = ref(null)
const selected = ref(null)
const notice = ref('')
const warning = ref('')
const endpoint = '/app/controller/leave.php'
const labels = { annual: 'Phép năm', used: 'Đã dùng', pending: 'Chờ duyệt', remaining: 'Còn lại' }
const days = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 1 })

function dateText(value) {
  const [date, time] = value.split(' ')
  return date.split('-').reverse().join('/') + (time ? ' · ' + time.slice(0, 5) : '')
}

async function askCancel(row) {
  selected.value = row
  await nextTick()
  dialog.value.showModal()
}

async function load(cancelRow = null) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  notice.value = warning.value = ''
  history.value = null
  try {
    if (cancelRow) {
      try {
        const result = await apiRequest(endpoint, {
          method: 'POST',
          body: { action: 'cancel', id: cancelRow.id, expected_status: cancelRow.status },
        })
        if (result.mail_sent === false) {
          warning.value = 'Đã hủy đơn nhưng chưa gửi được email. Vui lòng báo trực tiếp cho HR.'
        } else {
          notice.value = result.mail_sent ? 'Đã hủy đơn và gửi email cho HR.' : 'Đã hủy đơn.'
        }
      } catch (e) {
        if ([401, 403].includes(e.status)) throw e
        // Refresh even on conflict or lost response. Never retry a write automatically.
        warning.value = e.status ? e.message : 'Mất kết nối khi hủy. Hãy kiểm tra lại trạng thái đơn.'
      }
    }
    const result = await apiRequest(endpoint, {
      query: { view: 'history', year: year.value },
    })
    history.value = result
    year.value = result.year
    years.value = result.years
  } catch (e) {
    error.value = e.message
    if ([401, 403].includes(e.status)) emit('session-lost')
  } finally {
    busy.value = false
  }
}
function confirmCancel() {
  const row = selected.value
  dialog.value.close()
  selected.value = null
  load(row)
}
onMounted(() => load())
</script>

<template>
  <section class="panel requests" aria-labelledby="requests-title">
    <a href="#/employee">← Trang chủ</a>
    <h1 id="requests-title">Đơn của tôi</h1>
    <div class="filters">
      <label v-if="years.length">Năm
        <select v-model="year" :disabled="busy" @change="load()">
          <option v-for="y in years" :key="y" :value="y">{{ y }}</option>
        </select>
      </label>
      <a class="primary" href="#/employee/leave">Tạo đơn nghỉ phép</a>
    </div>
    <dialog ref="dialog" aria-labelledby="cancel-title" @close="selected = null">
      <template v-if="selected">
        <h2 id="cancel-title">Hủy đơn nghỉ phép?</h2>
        <p>{{ history.types[selected.leave_type] }} · {{ dateText(selected.start_date) }} – {{ dateText(selected.end_date) }}
          · {{ history.sessions[selected.half_day] }}</p>
        <p v-if="selected.status === 2">Đơn này đã được duyệt. Hệ thống sẽ gửi email báo HR khi bạn hủy.</p>
        <div class="filters">
          <button type="button" autofocus @click="dialog.close()">Giữ đơn</button>
          <button type="button" class="cancel" @click="confirmCancel">Xác nhận hủy</button>
        </div>
      </template>
    </dialog>
    <p v-if="notice" role="status" class="success">{{ notice }}</p>
    <p v-if="warning" role="alert" class="error">{{ warning }}</p>
    <p v-if="busy" role="status">Đang cập nhật danh sách đơn…</p>
    <p v-else-if="error" class="error" role="alert">{{ error }} <button @click="load()">Tải lại danh sách</button></p>
    <template v-else-if="history">
      <dl class="summary">
        <div v-for="(label, key) in labels" :key="key">
          <dt>{{ label }}</dt>
          <dd>{{ days.format(history.summary[key]) }} <small>ngày</small></dd>
        </div>
      </dl>
      <p v-if="!history.rows.length" role="status">Chưa có đơn nghỉ trong năm {{ history.year }}.</p>
      <div v-else class="scroll">
        <table>
          <caption class="sr-only">Đơn nghỉ phép năm {{ history.year }}</caption>
          <thead><tr><th>Ngày gửi</th><th>Loại nghỉ</th><th>Thời gian</th><th>Số ngày</th><th>Lý do</th><th>Trạng thái</th><th>Người duyệt / ngày duyệt</th><th>Thao tác</th></tr></thead>
          <tbody><tr v-for="r in history.rows" :key="r.id">
            <td>{{ dateText(r.created) }}</td>
            <td>{{ history.types[r.leave_type] }}</td>
            <td>{{ dateText(r.start_date) }}<template v-if="r.end_date !== r.start_date"> – {{ dateText(r.end_date) }}</template>
              <small>{{ history.sessions[r.half_day] }}</small>
            </td>
            <td>{{ days.format(r.days) }}</td>
            <td>{{ r.reason }}</td>
            <td><b :data-status="r.status">{{ history.statuses[r.status] }}</b>
              <small v-if="r.status === 3">{{ r.reject_reason }}</small>
            </td>
            <td>{{ r.reviewer || '—' }}<small v-if="r.approved_at">{{ dateText(r.approved_at) }}</small></td>
            <td><button v-if="r.can_cancel" type="button" class="cancel" @click="askCancel(r)">Hủy</button></td>
          </tr></tbody>
        </table>
      </div>
    </template>
  </section>
</template>

<style scoped>
h1 { margin-top: 16px }
dialog { width: min(430px, 92vw); border: 0; border-radius: 14px; padding: 24px; color: inherit }
dialog::backdrop { background: rgb(15 33 62 / 45%) }
.cancel { background: #fff1f2; color: #a22a40 }
.cancel:hover, dialog .cancel { background: #a22a40; color: white }
.filters { display: flex; align-items: center; gap: 12px; flex-wrap: wrap }
select { margin-left: 6px }
.summary { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin: 24px 0 }
.summary div { padding: 16px; background: #f3f6fc; border-radius: 10px }
.summary div:last-child { background: #e5f8f1; color: #086647 }
dd { margin: 6px 0 0; font-size: 24px; font-weight: 700 }
small { font-size: 13px; font-weight: 400 }
.scroll { overflow-x: auto }
table { border-collapse: collapse; min-width: 860px; width: 100% }
td, th { text-align: left; padding: 12px; border-bottom: 1px solid var(--line); max-width: 220px; overflow-wrap: anywhere }
td small { display: block; color: var(--muted); margin-top: 4px }
b[data-status="1"] { color: #895300 }
b[data-status="2"] { color: #086647 }
b[data-status="3"] { color: #a22a40 }
@media (max-width: 720px) { .summary { grid-template-columns: repeat(2, 1fr) } }
</style>
