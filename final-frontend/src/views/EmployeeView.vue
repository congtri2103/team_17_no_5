<script setup>
import { extendedApi } from '../services/features.js'
import { onMounted, ref } from 'vue'
import { ApiError, apiRequest } from '../services/api.js'
import {
  PER_PAGE_OPTIONS, buildQuery, dateText, deleteQuestion, editHash, emptyFilters, isFiltered, labelText,
  pageWindow, rowNumber, skillsText, statusClass, toggleValue,
} from './employeeList.js'

const emit = defineEmits(['session-lost'])

const ENDPOINT = '/app/controller/employee.php'

const items = ref([])
const pagination = ref({ page: 1, per_page: PER_PAGE_OPTIONS[0], total: 0, total_pages: 1 })
const loading = ref(true)
const loadError = ref('')
const keyword = ref('')
const filters = ref(emptyFilters())
// Giá trị bộ lọc đã bấm "Tìm kiếm" (đổi trang/dòng mỗi trang giữ nguyên bộ lọc đã áp dụng).
const applied = ref({ keyword: '', filters: emptyFilters() })
const perPage = ref(PER_PAGE_OPTIONS[0])
const options = ref({ departments: [], skills: [], job_titles: [], statuses: [] })
const optionsError = ref('')

const notice = ref('')
const actionError = ref('')
const pendingDelete = ref(null)
const deleting = ref(false)

// Bỏ qua phản hồi cũ khi người dùng bấm tìm/đổi trang liên tiếp.
let requestSeq = 0

// 401/403 = hết phiên, HR bị khóa hoặc sai quyền: báo cho khung ứng dụng đưa về đăng nhập.
function sessionLost(err) {
  if (err instanceof ApiError && (err.status === 401 || err.status === 403)) {
    emit('session-lost')
    return true
  }
  return false
}

async function loadOptions() {
  optionsError.value = ''
  try {
    const data = await apiRequest(ENDPOINT, { query: { resource: 'filters' } })
    options.value = {
      departments: Array.isArray(data?.departments) ? data.departments : [],
      skills: Array.isArray(data?.skills) ? data.skills : [],
      job_titles: Array.isArray(data?.job_titles) ? data.job_titles : [],
      statuses: Array.isArray(data?.statuses) ? data.statuses : [],
    }
  } catch (err) {
    if (sessionLost(err)) return
    optionsError.value = err?.message || 'Không tải được danh mục bộ lọc.'
  }
}

async function loadList(page = 1) {
  const seq = ++requestSeq
  loading.value = true
  loadError.value = ''
  try {
    const data = await apiRequest(ENDPOINT, {
      query: !extendedApi ? { q: applied.value.keyword, page, per_page: perPage.value } : buildQuery({ keyword: applied.value.keyword, filters: applied.value.filters, page, perPage: perPage.value }),
    })
    if (seq !== requestSeq) return
    if (!Array.isArray(data?.items) || !data?.pagination) {
      throw new ApiError('API nhân viên trả về dữ liệu không đúng cấu trúc.', 200)
    }
    items.value = data.items
    pagination.value = data.pagination
  } catch (err) {
    if (seq !== requestSeq) return
    if (sessionLost(err)) return
    items.value = []
    loadError.value = err?.message || 'Không tải được danh sách nhân viên.'
  } finally {
    if (seq === requestSeq) loading.value = false
  }
}

function search() {
  notice.value = ''
  actionError.value = ''
  applied.value = {
    keyword: keyword.value.trim(),
    filters: { ...filters.value, skills: [...filters.value.skills], statuses: [...filters.value.statuses] },
  }
  loadList(1)
}

function resetFilters() {
  keyword.value = ''
  filters.value = emptyFilters()
  search()
}

function changePerPage() {
  loadList(1)
}

function setSkill(code, on) {
  filters.value.skills = toggleValue(filters.value.skills, code, on)
}

function setStatus(id, on) {
  filters.value.statuses = toggleValue(filters.value.statuses, id, on)
}

function askDelete(item) {
  notice.value = ''
  actionError.value = ''
  pendingDelete.value = item
}

function cancelDelete() {
  pendingDelete.value = null
}

async function confirmDelete() {
  const target = pendingDelete.value
  if (!target || deleting.value) return
  deleting.value = true
  actionError.value = ''
  try {
    await apiRequest(ENDPOINT, { method: 'DELETE', body: { id: target.id } })
    pendingDelete.value = null
    notice.value = `Đã xóa nhân viên ${target.code} – ${target.name}.`
    // Nếu xóa dòng cuối của trang cuối thì lùi một trang để không rơi vào trang rỗng.
    const lastOnPage = items.value.length === 1 && pagination.value.page > 1
    await loadList(lastOnPage ? pagination.value.page - 1 : pagination.value.page)
  } catch (err) {
    if (sessionLost(err)) return
    pendingDelete.value = null
    actionError.value = err?.message || 'Không xóa được nhân viên.'
    // 404 = đã bị xóa ở nơi khác; 409 = có chấm công/nghỉ phép. Đọc lại danh sách để thấy dữ liệu mới nhất.
    await loadList(pagination.value.page)
  } finally {
    deleting.value = false
  }
}

onMounted(() => {
  if (extendedApi) loadOptions()
  loadList(1)
})
</script>

<template>
  <section class="employees" aria-labelledby="emp-title">
    <h1 id="emp-title">Nhân viên</h1>

    <form class="filter-form" role="search" @submit.prevent="search">
      <div class="row">
        <div class="field grow">
          <label for="emp-keyword">Từ khóa</label>
          <input id="emp-keyword" v-model="keyword" type="search" maxlength="100" placeholder="Mã, tên, email hoặc số điện thoại" />
        </div>
        <div v-if="extendedApi" class="field">
          <label for="emp-dept">Phòng ban</label>
          <select id="emp-dept" v-model="filters.department_id">
            <option value="">Tất cả</option>
            <option v-for="d in options.departments" :key="d.id" :value="d.id">{{ d.name }}</option>
          </select>
        </div>
        <div v-if="extendedApi" class="field">
          <label for="emp-title-filter">Chức danh</label>
          <select id="emp-title-filter" v-model="filters.job_title">
            <option value="">Tất cả</option>
            <option v-for="t in options.job_titles" :key="t.id" :value="t.id">{{ t.name }}</option>
          </select>
        </div>
      </div>

      <fieldset v-if="extendedApi" class="checks">
        <legend>Kỹ năng (ít nhất một)</legend>
        <label v-for="s in options.skills" :key="s.code" class="check">
          <input type="checkbox" class="skill-check" :value="s.code" :checked="filters.skills.includes(s.code)"
                 @change="setSkill(s.code, $event.target.checked)" /> {{ s.name }}
        </label>
      </fieldset>

      <fieldset v-if="extendedApi" class="checks">
        <legend>Trạng thái</legend>
        <label v-for="st in options.statuses" :key="st.id" class="check">
          <input type="checkbox" class="status-check" :value="st.id" :checked="filters.statuses.includes(st.id)"
                 @change="setStatus(st.id, $event.target.checked)" /> {{ st.name }}
        </label>
      </fieldset>

      <p v-if="optionsError" class="error" role="alert">{{ optionsError }}</p>

      <div class="actions">
        <button type="submit" :disabled="loading">Tìm kiếm</button>
        <button type="button" class="secondary" :disabled="loading" @click="resetFilters">Đặt lại</button>
      </div>
    </form>

    <p v-if="notice" class="success" role="status">{{ notice }}</p>
    <p v-if="actionError" class="error" role="alert">{{ actionError }}</p>

    <div v-if="pendingDelete" class="confirm" role="alertdialog" aria-labelledby="emp-del-q">
      <p id="emp-del-q">{{ deleteQuestion(pendingDelete) }}</p>
      <div class="actions">
        <button type="button" class="danger" :disabled="deleting" @click="confirmDelete">{{ deleting ? 'Đang xóa…' : 'OK' }}</button>
        <button type="button" class="secondary" :disabled="deleting" @click="cancelDelete">Hủy</button>
      </div>
    </div>

    <p v-if="loading" role="status" class="state">Đang tải danh sách nhân viên…</p>

    <div v-else-if="loadError" class="state error" role="alert">
      <p>{{ loadError }}</p>
      <button type="button" @click="loadList(pagination.page)">Thử lại</button>
    </div>

    <template v-else>
      <p class="count" role="status">Số nhân viên tìm thấy: {{ pagination.total }}</p>
      <p v-if="!items.length" class="state">
        {{ isFiltered(applied.keyword, applied.filters) ? 'Không có nhân viên nào khớp bộ lọc.' : 'Không có nhân viên để hiển thị.' }}
      </p>
      <div v-else class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>STT</th><th>Mã</th><th>Họ và tên</th><th>Phòng ban</th><th>Chức danh</th>
              <th>Cấp bậc</th><th>Kỹ năng</th><th>Hợp đồng</th><th>Ngày vào làm</th><th>Trạng thái</th><th v-if="extendedApi">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(item, index) in items" :key="item.id">
              <td>{{ rowNumber(index, pagination) }}</td>
              <td>{{ item.code }}</td>
              <td v-if="!extendedApi">{{ item.name }}</td>
              <td v-else><a class="edit-link" :href="editHash(item)">{{ item.name }}</a></td>
              <td>{{ labelText(item.department_name) }}</td>
              <td>{{ labelText(item.job_title_label) }}</td>
              <td>{{ labelText(item.level_label) }}</td>
              <td>{{ skillsText(item) }}</td>
              <td>{{ labelText(item.contract_label) }}</td>
              <td class="nowrap">{{ dateText(item.join_date) }}</td>
              <td><span class="tag" :class="statusClass(item)">{{ labelText(item.status_label) }}</span></td>
              <td v-if="extendedApi" class="nowrap">
                <a class="btn-link" :href="editHash(item)" :aria-label="`Sửa nhân viên ${item.code}`">Sửa</a>
                <button type="button" class="secondary del" :disabled="deleting" :aria-label="`Xóa nhân viên ${item.code}`" @click="askDelete(item)">Xóa</button>
              </td>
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
.filter-form { display: grid; gap: 12px; margin-bottom: 16px; }
.row { display: flex; flex-wrap: wrap; gap: 12px; }
.field { display: grid; gap: 6px; }
.field.grow { flex: 1 1 220px; }
.field label { font-weight: 600; }
.checks { display: flex; flex-wrap: wrap; gap: 6px 16px; padding: 8px 12px; border: 1px solid #bfe0f7; border-radius: 8px; }
.checks legend { font-weight: 600; padding: 0 6px; }
.check { display: inline-flex; gap: 6px; align-items: center; font-weight: 400; }
.actions { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
input, select { font: inherit; padding: 9px 11px; border: 1px solid #9fc3de; border-radius: 6px; background: #fff; color: inherit; max-width: 100%; }
input[type="checkbox"] { padding: 0; }
input:focus-visible, select:focus-visible { outline: 3px solid #17324d; outline-offset: 1px; }
.confirm { margin: 12px 0; padding: 14px 16px; border: 1px solid #e0b4b4; border-radius: 8px; background: #fff7f7; }
.pager { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-top: 16px; }
.state { margin: 18px 0; }
.count { margin: 12px 0 8px; font-weight: 600; }
.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 15px; }
th, td { padding: 9px 10px; text-align: left; border-bottom: 1px solid #d7e8f5; vertical-align: top; }
th { background: #eaf4fc; white-space: nowrap; }
.nowrap { white-space: nowrap; }
.btn-link { display: inline-block; margin-right: 6px; padding: 6px 10px; border-radius: 6px; background: #e2eef8; color: #17324d; text-decoration: none; }
.tag { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: 13px; font-weight: 600; white-space: nowrap; background: #eef2f5; color: #526e84; }
.tag.status-ok { background: #edf8f0; color: #22683b; }
.tag.status-off { background: #fff0f0; color: #9b2525; }
/* Nút dùng kiểu chung của style.css; ghi đè để không bị width:100% trên màn nhỏ. */
button { width: auto; }
button.secondary { color: #17324d; background: #e2eef8; }
button.secondary:hover { background: #cfe3f3; }
button.danger { background: #9b2525; color: #fff; }
@media (max-width: 520px) { .employees { padding: 18px; } button { width: auto; } }
</style>
