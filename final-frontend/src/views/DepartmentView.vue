<script setup>
import { extendedApi } from '../services/features.js'
import { onMounted, ref, watch } from 'vue'
import { ApiError, apiRequest } from '../services/api.js'
import {
  PER_PAGE_OPTIONS, emptyForm, formFromDepartment, managerOptionLabel, managerText, pageWindow, rowNumber, splitErrors, toPayload,
} from './departmentForm.js'

const emit = defineEmits(['session-lost'])

const ENDPOINT = '/app/controller/department.php'

// 401/403 = hết phiên, HR bị khóa hoặc sai quyền: báo cho khung ứng dụng đưa về đăng nhập.
function sessionLost(err) {
  if (err instanceof ApiError && (err.status === 401 || err.status === 403)) {
    emit('session-lost')
    return true
  }
  return false
}

const items = ref([])
const pagination = ref({ page: 1, per_page: PER_PAGE_OPTIONS[0], total: 0, total_pages: 1 })
const loading = ref(true)
const loadError = ref('')
const keyword = ref('')
const appliedKeyword = ref('')
const perPage = ref(PER_PAGE_OPTIONS[0])

const showForm = ref(false)
const dialog = ref(null)
watch(showForm, open => {
  if (open) dialog.value.showModal()
  else dialog.value.close()
}, { flush:'post' })
const editingId = ref(null)
const opening = ref(false)
const editError = ref('')
const form = ref(emptyForm())
const fieldErrors = ref({})
const formError = ref('')
const saving = ref(false)
const notice = ref('')
const managers = ref([])
const managersError = ref('')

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
      throw new ApiError('API phòng ban trả về dữ liệu không đúng cấu trúc.', 200)
    }
    items.value = data.items
    pagination.value = data.pagination
  } catch (err) {
    if (seq !== requestSeq) return
    if (sessionLost(err)) return
    items.value = []
    loadError.value = err?.message || 'Không tải được danh sách phòng ban.'
  } finally {
    if (seq === requestSeq) loading.value = false
  }
}

async function loadManagers() {
  managersError.value = ''
  try {
    const data = await apiRequest(ENDPOINT, { query: { resource: 'managers' } })
    managers.value = Array.isArray(data?.items) ? data.items : []
  } catch (err) {
    if (sessionLost(err)) return
    managers.value = []
    managersError.value = err?.message || 'Không tải được danh sách nhân viên.'
  }
}

function search() {
  appliedKeyword.value = keyword.value.trim()
  loadList(1)
}

function changePerPage() {
  loadList(1)
}

function openForm() {
  editingId.value = null
  editError.value = ''
  form.value = emptyForm()
  fieldErrors.value = {}
  formError.value = ''
  notice.value = ''
  showForm.value = true
  loadManagers()
}

// Sửa: điền sẵn dữ liệu đọc lại từ DB (GET ?id=), không dùng dòng đang hiển thị trong bảng.
async function removeDepartment(item) {
  if (!confirm('Bạn có chắc chắn muốn xóa phòng ban ' + item.name + '?')) return
  saving.value = true
  editError.value = notice.value = ''
  try {
    await apiRequest(ENDPOINT, { method: 'DELETE', body: { id: item.id } })
    notice.value = 'Đã xóa phòng ban.'
    await loadList(Math.max(1, pagination.value.page - (items.value.length === 1 ? 1 : 0)))
  } catch (e) {
    if (!sessionLost(e)) editError.value = e.message
  } finally { saving.value = false }
}

async function openEdit(item) {
  if (opening.value) return
  opening.value = true
  notice.value = ''
  editError.value = ''
  try {
    const data = await apiRequest(ENDPOINT, { query: { id: item.id } })
    editingId.value = data.id
    form.value = formFromDepartment(data)
    fieldErrors.value = {}
    formError.value = ''
    showForm.value = true
    await loadManagers()
  } catch (err) {
    if (sessionLost(err)) return
    editError.value = err instanceof ApiError && err.status === 404
      ? 'Phòng ban không còn tồn tại. Danh sách đã được tải lại.'
      : (err?.message || 'Không mở được phòng ban.')
    await loadList(pagination.value.page)
  } finally {
    opening.value = false
  }
}

function closeForm() {
  showForm.value = false
}

async function save() {
  saving.value = true
  fieldErrors.value = {}
  formError.value = ''
  try {
    const editing = editingId.value !== null
    const saved = await apiRequest(ENDPOINT, editing
      ? { method: 'PUT', body: { id: editingId.value, ...toPayload(form.value) } }
      : { method: 'POST', body: toPayload(form.value) })
    showForm.value = false
    editingId.value = null
    notice.value = `Đã lưu phòng ban ${saved?.name ?? ''}.`
    // Danh sách luôn đọc lại từ DB. Sửa giữ từ khóa và trang đang xem; Thêm quay về trang 1.
    if (editing) {
      await loadList(pagination.value.page)
    } else {
      keyword.value = ''
      appliedKeyword.value = ''
      await loadList(1)
    }
  } catch (err) {
    if (sessionLost(err)) return
    if (err instanceof ApiError && err.status === 422) {
      const { byField, general } = splitErrors(err.errors)
      fieldErrors.value = byField
      formError.value = Object.keys(byField).length ? '' : (general[0] || err.message)
    } else {
      formError.value = err?.message || 'Không lưu được phòng ban.'
    }
  } finally {
    saving.value = false
  }
}

onMounted(() => loadList(1))
</script>

<template>
  <section class="departments" aria-labelledby="dept-title">
    <h1 id="dept-title">Phòng ban</h1>

    <form class="search-bar" role="search" @submit.prevent="search">
      <label for="dept-keyword">Từ khóa</label>
      <input id="dept-keyword" v-model="keyword" type="search" maxlength="100" placeholder="Mã hoặc tên phòng ban" />
      <button type="submit" :disabled="loading">Tìm kiếm</button>
      <button type="button" :disabled="showForm" @click="openForm">Thêm mới</button>
    </form>

    <p v-if="notice" class="success" role="status">{{ notice }}</p>
    <p v-if="editError" class="error" role="alert">{{ editError }}</p>

    <dialog ref="dialog" aria-labelledby="dept-form-title" @cancel.prevent="!saving && closeForm()" @click.self="!saving && closeForm()">
    <form v-if="showForm" class="dept-form" novalidate aria-labelledby="dept-form-title" @submit.prevent="save">
      <button class="secondary close" type="button" :disabled="saving" aria-label="Đóng" @click="closeForm">×</button>
      <h2 id="dept-form-title">{{ editingId === null ? 'Thêm phòng ban' : 'Sửa phòng ban' }}</h2>
      <p v-if="formError" class="error" role="alert">{{ formError }}</p>

      <div class="field">
        <label for="dept-code">Mã phòng ban <span class="req">*</span></label>
        <input id="dept-code" v-model="form.code" type="text" maxlength="40" autocomplete="off"
               :aria-invalid="!!fieldErrors.code" :aria-describedby="fieldErrors.code ? 'dept-code-err' : undefined" />
        <p v-if="fieldErrors.code" id="dept-code-err" class="field-error">{{ fieldErrors.code }}</p>
      </div>

      <div class="field">
        <label for="dept-name">Tên phòng ban <span class="req">*</span></label>
        <input id="dept-name" v-model="form.name" type="text" autocomplete="off"
               :aria-invalid="!!fieldErrors.name" :aria-describedby="fieldErrors.name ? 'dept-name-err' : undefined" />
        <p v-if="fieldErrors.name" id="dept-name-err" class="field-error">{{ fieldErrors.name }}</p>
      </div>

      <div class="field">
        <label for="dept-manager">Trưởng phòng</label>
        <select id="dept-manager" v-model="form.manager_id"
                :aria-invalid="!!fieldErrors.manager_id" :aria-describedby="fieldErrors.manager_id ? 'dept-manager-err' : undefined">
          <option value="">— Chưa chọn —</option>
          <option v-for="employee in managers" :key="employee.id" :value="employee.id">{{ managerOptionLabel(employee) }}</option>
        </select>
        <p v-if="managersError" class="field-error">{{ managersError }}</p>
        <p v-else-if="!managers.length" class="hint">Công ty chưa có nhân viên đang làm; có thể gán trưởng phòng sau.</p>
        <p v-if="fieldErrors.manager_id" id="dept-manager-err" class="field-error">{{ fieldErrors.manager_id }}</p>
      </div>

      <div class="field">
        <label for="dept-desc">Mô tả</label>
        <textarea id="dept-desc" v-model="form.description" rows="3"
                  :aria-invalid="!!fieldErrors.description" :aria-describedby="fieldErrors.description ? 'dept-desc-err' : undefined"></textarea>
        <p v-if="fieldErrors.description" id="dept-desc-err" class="field-error">{{ fieldErrors.description }}</p>
      </div>

      <div class="actions">
        <button type="submit" :disabled="saving">{{ saving ? 'Đang lưu…' : 'Lưu' }}</button>
        <button type="button" class="secondary" :disabled="saving" @click="closeForm">Hủy</button>
      </div>
    </form>

    </dialog>
    <p v-if="loading" role="status" class="state">Đang tải danh sách phòng ban…</p>

    <div v-else-if="loadError" class="state error" role="alert">
      <p>{{ loadError }}</p>
      <button type="button" @click="loadList(pagination.page)">Thử lại</button>
    </div>

    <template v-else>
      <p class="count" role="status">Số phòng ban tìm thấy: {{ pagination.total }}</p>
      <p v-if="!items.length" class="state">
        {{ appliedKeyword ? 'Không có phòng ban nào khớp từ khóa.' : 'Công ty chưa có phòng ban. Bấm “Thêm mới” để tạo.' }}
      </p>
      <div v-else class="table-wrap">
        <table>
          <thead>
            <tr><th>STT</th><th>Mã</th><th>Tên phòng ban</th><th>Trưởng phòng</th><th class="num">Số nhân viên</th><th v-if="extendedApi">Thao tác</th></tr>
          </thead>
          <tbody>
            <tr v-for="(item, index) in items" :key="item.id">
              <td>{{ rowNumber(index, pagination) }}</td>
              <td>{{ item.code }}</td>
              <td>{{ item.name }}</td>
              <td>{{ managerText(item) }}</td>
              <td class="num">{{ item.employee_count }}</td>
              <td v-if="extendedApi">
                <button type="button" class="secondary" :disabled="opening || saving" :aria-label="`Sửa phòng ban ${item.code}`" @click="openEdit(item)">Sửa</button>
                <button type="button" :disabled="saving || opening || showForm" @click="removeDepartment(item)">Xóa</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="pager">
        <label for="dept-per-page">Số dòng / trang</label>
        <select id="dept-per-page" v-model.number="perPage" @change="changePerPage">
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
.departments { margin-top: 32px; padding: 30px; border: 1px solid #bfe0f7; border-radius: 12px; background: #fff; }
.search-bar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-bottom: 16px; }
.search-bar input { flex: 1 1 200px; }
input, select, textarea { font: inherit; padding: 9px 11px; border: 1px solid #9fc3de; border-radius: 6px; background: #fff; color: inherit; max-width: 100%; }
input:focus-visible, select:focus-visible, textarea:focus-visible { outline: 3px solid #17324d; outline-offset: 1px; }
input[aria-invalid="true"], select[aria-invalid="true"], textarea[aria-invalid="true"] { border-color: #9b2525; }
dialog { width:min(540px,92vw); border:0; padding:0; color:inherit; border-radius:12px }
dialog::backdrop { background:rgba(12,36,58,.5) }
.close { float:right; padding:4px 10px }
.dept-form { margin: 0; padding: 20px; border: 1px solid #bfe0f7; border-radius: 10px; background: #f6fbff; }
.field { display: grid; gap: 6px; margin-bottom: 14px; }
.field label { font-weight: 600; }
.req { color: #9b2525; }
.field-error { margin: 0; color: #9b2525; font-size: 14px; line-height: 1.4; }
.hint { margin: 0; color: #526e84; font-size: 14px; line-height: 1.4; }
.actions, .pager { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
.pager { margin-top: 16px; }
.state { margin: 18px 0; }
.count { margin: 12px 0 8px; font-weight: 600; }
.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; }
th, td { padding: 10px 12px; text-align: left; border-bottom: 1px solid #d7e8f5; }
th { background: #eaf4fc; white-space: nowrap; }
.num { text-align: right; }
/* Nút dùng kiểu chung của style.css; ở đây chỉ ghi đè để không bị width:100% trên màn nhỏ. */
button { width: auto; }
button.secondary { color: #17324d; background: #e2eef8; }
button.secondary:hover { background: #cfe3f3; }
@media (max-width: 520px) { .departments { padding: 18px; } button { width: auto; } }
</style>
