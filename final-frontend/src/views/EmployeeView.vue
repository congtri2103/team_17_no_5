<script setup>
import { onMounted, ref } from 'vue'
import { ApiError, apiRequest } from '../services/api.js'
import {
  PER_PAGE_OPTIONS, dateText, labelText, pageWindow, rowNumber, skillsText, statusClass,
} from './employeeList.js'

const emit = defineEmits(['session-lost'])

const ENDPOINT = '/app/controller/employee.php'

const items = ref([])
const pagination = ref({ page: 1, per_page: PER_PAGE_OPTIONS[0], total: 0, total_pages: 1 })
const loading = ref(true)
const loadError = ref('')
const keyword = ref('')
const appliedKeyword = ref('')
const perPage = ref(PER_PAGE_OPTIONS[0])

// Bỏ qua phản hồi cũ khi người dùng bấm tìm/đổi trang liên tiếp.
let requestSeq = 0

async function loadList(page = 1) {
  const seq = ++requestSeq
  loading.value = true
  loadError.value = ''
  try {
    const data = await apiRequest(ENDPOINT, {
      query: { q: appliedKeyword.value, page, per_page: perPage.value },
    })
    if (seq !== requestSeq) return
    if (!Array.isArray(data?.items) || !data?.pagination) {
      throw new ApiError('API nhân viên trả về dữ liệu không đúng cấu trúc.', 200)
    }
    items.value = data.items
    pagination.value = data.pagination
  } catch (err) {
    if (seq !== requestSeq) return
    // 401/403 = hết phiên, HR bị khóa hoặc sai quyền: báo cho khung ứng dụng đưa về đăng nhập.
    if (err instanceof ApiError && (err.status === 401 || err.status === 403)) {
      emit('session-lost')
      return
    }
    items.value = []
    loadError.value = err?.message || 'Không tải được danh sách nhân viên.'
  } finally {
    if (seq === requestSeq) loading.value = false
  }
}

function search() {
  appliedKeyword.value = keyword.value.trim()
  loadList(1)
}

function changePerPage() {
  loadList(1)
}

onMounted(() => loadList(1))
</script>

<template>
  <section class="employees" aria-labelledby="emp-title">
    <h1 id="emp-title">Nhân viên</h1>

    <form class="search-bar" role="search" @submit.prevent="search">
      <label for="emp-keyword">Từ khóa</label>
      <input id="emp-keyword" v-model="keyword" type="search" maxlength="100" placeholder="Mã, tên, email hoặc số điện thoại" />
      <button type="submit" :disabled="loading">Tìm kiếm</button>
    </form>

    <p v-if="loading" role="status" class="state">Đang tải danh sách nhân viên…</p>

    <div v-else-if="loadError" class="state error" role="alert">
      <p>{{ loadError }}</p>
      <button type="button" @click="loadList(pagination.page)">Thử lại</button>
    </div>

    <template v-else>
      <p class="count" role="status">Số nhân viên tìm thấy: {{ pagination.total }}</p>
      <p v-if="!items.length" class="state">
        {{ appliedKeyword ? 'Không có nhân viên nào khớp từ khóa.' : 'Công ty chưa có nhân viên.' }}
      </p>
      <div v-else class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>STT</th><th>Mã</th><th>Họ và tên</th><th>Phòng ban</th><th>Chức danh</th>
              <th>Cấp bậc</th><th>Kỹ năng</th><th>Hợp đồng</th><th>Ngày vào làm</th><th>Trạng thái</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(item, index) in items" :key="item.id">
              <td>{{ rowNumber(index, pagination) }}</td>
              <td>{{ item.code }}</td>
              <td>{{ item.name }}</td>
              <td>{{ labelText(item.department_name) }}</td>
              <td>{{ labelText(item.job_title_label) }}</td>
              <td>{{ labelText(item.level_label) }}</td>
              <td>{{ skillsText(item) }}</td>
              <td>{{ labelText(item.contract_label) }}</td>
              <td class="nowrap">{{ dateText(item.join_date) }}</td>
              <td><span class="tag" :class="statusClass(item)">{{ labelText(item.status_label) }}</span></td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="pager">
        <label for="emp-per-page">Số dòng / trang</label>
        <select id="emp-per-page" v-model.number="perPage" @change="changePerPage">
          <option v-for="n in PER_PAGE_OPTIONS" :key="n" :value="n">{{ n }}</option>
        </select>
        <button type="button" class="secondary" :disabled="!pageWindow(pagination).hasPrev" @click="loadList(pagination.page - 1)">Trước</button>
        <span>Trang {{ pageWindow(pagination).page }} / {{ pageWindow(pagination).total }}</span>
        <button type="button" class="secondary" :disabled="!pageWindow(pagination).hasNext" @click="loadList(pagination.page + 1)">Sau</button>
      </div>
    </template>
  </section>
</template>

<style scoped>
.employees { margin-top: 32px; padding: 30px; border: 1px solid #bfe0f7; border-radius: 12px; background: #fff; }
.search-bar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-bottom: 16px; }
.search-bar input { flex: 1 1 200px; }
input, select { font: inherit; padding: 9px 11px; border: 1px solid #9fc3de; border-radius: 6px; background: #fff; color: inherit; max-width: 100%; }
input:focus-visible, select:focus-visible { outline: 3px solid #17324d; outline-offset: 1px; }
.pager { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-top: 16px; }
.state { margin: 18px 0; }
.count { margin: 12px 0 8px; font-weight: 600; }
.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 15px; }
th, td { padding: 9px 10px; text-align: left; border-bottom: 1px solid #d7e8f5; vertical-align: top; }
th { background: #eaf4fc; white-space: nowrap; }
.nowrap { white-space: nowrap; }
.tag { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: 13px; font-weight: 600; white-space: nowrap; background: #eef2f5; color: #526e84; }
.tag.status-ok { background: #edf8f0; color: #22683b; }
.tag.status-off { background: #fff0f0; color: #9b2525; }
/* Nút dùng kiểu chung của style.css; ghi đè để không bị width:100% trên màn nhỏ. */
button { width: auto; }
button.secondary { color: #17324d; background: #e2eef8; }
button.secondary:hover { background: #cfe3f3; }
@media (max-width: 520px) { .employees { padding: 18px; } button { width: auto; } }
</style>
