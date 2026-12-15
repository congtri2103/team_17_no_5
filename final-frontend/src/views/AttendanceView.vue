<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { apiRequest, ApiError } from '../services/api.js'

const emit = defineEmits(['auth-required'])
const busy = ref(false)
const error = ref('')
const monthInput = ref('')
const result = ref(null)
let request

const monthLabel = computed(() => {
  const [year, month] = (result.value?.month || '').split('-')
  return year ? `${month}/${year}` : ''
})

async function load(page = 1, month = result.value?.month || monthInput.value) {
  request?.abort()
  const current = new AbortController()
  request = current
  busy.value = true
  error.value = ''
  result.value = null
  try {
    const data = await apiRequest('/app/controller/attendance.php', {
      query: { ...(month ? { month } : {}), page, per_page: 20 }, signal: current.signal,
    })
    if (!Array.isArray(data?.items) || !data?.company || !data?.pagination
      || !/^\d{4}-\d{2}$/.test(data.month)) {
      throw new ApiError('Không đọc được bảng công. Vui lòng thử lại.', 200)
    }
    if (current.signal.aborted) return
    result.value = data
    monthInput.value = data.month
  } catch (e) {
    if (current.signal.aborted) return
    error.value = e.status === 401 ? 'Bạn chưa đăng nhập. Hãy đăng nhập bằng tài khoản HR.' : e.message
    if (e.status === 401 || e.status === 403) emit('auth-required', e.status)
  } finally {
    if (request === current) busy.value = false
  }
}

const day = (value) => value.split('-').reverse().join('/')
const time = (value) => value?.slice(11, 16) || '—'
onMounted(() => load())
onBeforeUnmount(() => request?.abort())
</script>

<template>
  <section class="attendance-view" aria-labelledby="attendance-title">
    <h1 id="attendance-title">Bảng công</h1>
    <form class="month-form" @submit.prevent="load(1, monthInput)">
      <label for="attendance-month">Tháng</label>
      <input id="attendance-month" v-model="monthInput" type="month" required :disabled="busy" />
      <button type="submit" :disabled="busy">Xem</button>
    </form>
    <p v-if="busy" role="status">Đang tải bảng công…</p>
    <section v-else-if="error" class="error" role="alert">
      <p>{{ error }}</p>
      <button type="button" @click="load()">Thử lại</button>
    </section>
    <section v-else-if="result" class="attendance-panel" aria-label="Dữ liệu công">
      <h2>{{ result.company.name }} · Tháng {{ monthLabel }}</h2>
      <p v-if="!result.items.length" role="status">Chưa có dữ liệu công trong tháng này.</p>
      <template v-else>
        <p>{{ result.pagination.total }} bản ghi · Trang {{ result.pagination.page }}/{{ result.pagination.total_pages }}</p>
        <div class="table-scroll" role="region" aria-label="Bảng công chi tiết" tabindex="0">
          <table>
            <caption class="sr-only">Công tháng {{ monthLabel }} của {{ result.company.name }}</caption>
            <thead><tr>
              <th scope="col">Mã NV</th><th scope="col">Họ và tên</th><th scope="col">Ngày</th>
              <th scope="col">Giờ vào</th><th scope="col">Giờ ra</th>
              <th scope="col">Muộn (phút)</th><th scope="col">Sớm (phút)</th><th scope="col">Làm việc (phút)</th>
            </tr></thead>
            <tbody><tr v-for="item in result.items" :key="item.id">
              <td>{{ item.employee_code }}</td><td>{{ item.employee_name }}</td><td>{{ day(item.work_date) }}</td>
              <td>{{ time(item.check_in) }}</td>
              <td><span v-if="item.check_out === null" class="missing">Thiếu giờ ra</span><template v-else>{{ time(item.check_out) }}</template></td>
              <td :class="{ flagged: item.late_minutes > 0 }">{{ item.late_minutes }}</td>
              <td :class="{ flagged: item.early_minutes > 0 }">{{ item.early_minutes }}</td>
              <td>{{ item.work_minutes }}</td>
            </tr></tbody>
          </table>
        </div>
        <nav class="pagination" aria-label="Phân trang bảng công">
          <button type="button" :disabled="result.pagination.page <= 1" @click="load(result.pagination.page - 1)">Trang trước</button>
          <button type="button" :disabled="result.pagination.page >= result.pagination.total_pages" @click="load(result.pagination.page + 1)">Trang sau</button>
        </nav>
      </template>
    </section>
  </section>
</template>

<style scoped>
.attendance-view { max-width: 1200px; margin: 32px auto; }
.month-form { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin: 24px 0; }
input { font: inherit; padding: 10px; border: 1px solid #526e84; border-radius: 6px; background: #fff; }
.attendance-panel { padding: 24px; background: #fff; border: 1px solid #bfe0f7; border-radius: 12px; }
.table-scroll { overflow-x: auto; }
table { border-collapse: collapse; width: 100%; white-space: nowrap; }
th, td { padding: 12px; text-align: left; border-bottom: 1px solid #d9e8f2; }
th { color: #17324d; background: #edf5fb; }
.missing, .flagged { color: #9b2525; font-weight: 600; }
.pagination { display: flex; justify-content: space-between; gap: 12px; margin-top: 20px; }
.error p { margin-top: 0; }
.sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
@media (max-width: 520px) { .attendance-panel { padding: 12px; } .month-form button, .pagination button { width: auto; } }
</style>
