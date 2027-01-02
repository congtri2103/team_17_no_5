<script setup>
import { onMounted, reactive, ref } from 'vue'
import { apiRequest } from '../services/api.js'

const emit = defineEmits(['auth-required'])
const api = '/app/controller/admin_users.php'

const props = defineProps({initialStatus: {type:String, default:''}})
const filter = reactive({ status: props.initialStatus, q: '', reset_requested: false, per_page: '10' })
const items = ref([])
const pagination = ref({ page: 1, per_page: 10, total: 0, total_pages: 1 })
const busy = ref(false)
const error = ref('')
const message = ref('')
const avatarPreview = ref(null)

const STATUS_LABELS = { 0: 'Chưa kích hoạt', 1: 'Hoạt động', 2: 'Bị khóa' }

import { assetUrl as avatarSrc } from '../services/api.js'

async function load(page = 1) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    const data = await apiRequest(api, {
      query: {
        status: filter.status,
        q: filter.q.trim(),
        reset_requested: filter.reset_requested ? '1' : '',
        per_page: filter.per_page,
        page,
      },
    })
    items.value = data.items || []
    pagination.value = data.pagination || { page: 1, per_page: 10, total: 0, total_pages: 1 }
  } catch (e) {
    error.value = e.message
    if ([401, 403].includes(e.status)) emit('auth-required', e.status)
  } finally {
    busy.value = false
  }
}

async function runAction(action, row, confirmText) {
  if (busy.value || !confirm(confirmText)) return
  busy.value = true
  error.value = ''
  message.value = ''
  try {
    await apiRequest(api, { method: 'POST', body: { action, id: row.id } })
    message.value =
      action === 'lock'
        ? `Đã khóa tài khoản ${row.email}.`
        : action === 'unlock'
          ? `Đã mở khóa tài khoản ${row.email}.`
          : action === 'delete'
            ? `Đã xóa tài khoản công ty ${row.company_name}.`
            : `Đã cấp lại mật khẩu và gửi email cho ${row.email}.`
    busy.value = false
    await load(action === 'delete' && items.value.length === 1 ? Math.max(1, pagination.value.page - 1) : pagination.value.page)
  } catch (e) {
    error.value = e.message
    if ([401, 403].includes(e.status)) emit('auth-required', e.status)
  } finally {
    busy.value = false
  }
}

onMounted(() => load(1))
</script>

<template>
  <section class="panel">
    <a href="#/admin">← Trang chủ Admin</a>
    <h1>Quản lý tài khoản công ty (HR)</h1>

    <form class="filters" @submit.prevent="load(1)">
      <label>
        Trạng thái
        <select v-model="filter.status">
          <option value="">Tất cả</option>
          <option value="0">Chưa kích hoạt</option>
          <option value="1">Hoạt động</option>
          <option value="2">Bị khóa</option>
        </select>
      </label>
      <label>
        Từ khóa (Email / Tên)
        <input v-model="filter.q" type="text" maxlength="100" />
      </label>
      <label class="chk">
        <input v-model="filter.reset_requested" type="checkbox" />
        Yêu cầu reset mật khẩu
      </label>
      <label>
        Số dòng
        <select v-model="filter.per_page">
          <option value="10">10</option>
          <option value="20">20</option>
        </select>
      </label>
      <button type="submit" :disabled="busy">Tìm kiếm</button>
    </form>

    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <p v-if="message" class="success" role="status">{{ message }}</p>

    <div class="scroll">
      <table>
        <thead>
          <tr>
            <th>Công ty</th>
            <th>HR</th>
            <th>Ảnh</th>
            <th>Trạng thái</th>
            <th>Yêu cầu reset</th>
            <th>Thao tác</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="r in items" :key="r.id">
            <td>{{ r.company_name }}<br /><code>{{ r.company_code }}</code></td>
            <td>{{ r.name }}<br /><code>{{ r.email }}</code></td>
            <td>
              <button
                v-if="avatarSrc(r.avatar)"
                type="button"
                class="avatar-btn"
                @click="avatarPreview = avatarSrc(r.avatar)"
              >
                <img :src="avatarSrc(r.avatar)" alt="Avatar" class="thumb" />
              </button>
              <span v-else>—</span>
            </td>
            <td>{{ STATUS_LABELS[r.status] || r.status }}</td>
            <td>{{ r.reset_requested == 1 ? 'Có' : 'Không' }}</td>
            <td class="actions">
              <button
                v-if="r.reset_requested == 1"
                type="button"
                :disabled="busy"
                @click="runAction('reset_password', r, `Cấp lại mật khẩu mới và gửi email cho ${r.email}?`)"
              >
                Reset mật khẩu
              </button>
              <button
                v-if="r.status == 1"
                type="button"
                :disabled="busy"
                @click="runAction('lock', r, `Khóa tài khoản ${r.email}? Nhân viên công ty này cũng sẽ bị chặn đăng nhập.`)"
              >
                Khóa
              </button>
              <button
                v-if="r.status == 2"
                type="button"
                :disabled="busy"
                @click="runAction('unlock', r, `Mở khóa tài khoản ${r.email}?`)"
              >
                Mở khóa
              </button>
              <button
                type="button"
                :disabled="busy"
                @click="runAction('delete', r, `Xóa tài khoản công ty ${r.company_name}?`)"
              >
                Xóa
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <p v-if="!items.length && !busy">Không có tài khoản phù hợp.</p>

    <div class="pager">
      <button type="button" :disabled="busy || pagination.page <= 1" @click="load(pagination.page - 1)">Trước</button>
      <span>{{ pagination.page }} / {{ pagination.total_pages }}</span>
      <button type="button" :disabled="busy || pagination.page >= pagination.total_pages" @click="load(pagination.page + 1)">Sau</button>
    </div>

    <div v-if="avatarPreview" class="modal-backdrop" @click.self="avatarPreview = null">
      <div class="modal-box" role="dialog" aria-label="Xem ảnh đại diện">
        <button type="button" class="close-x" aria-label="Đóng" @click="avatarPreview = null">×</button>
        <img :src="avatarPreview" alt="Ảnh đại diện cỡ lớn" class="large-avatar" />
        <button type="button" @click="avatarPreview = null">Đóng</button>
      </div>
    </div>
  </section>
</template>

<style scoped>
.filters { display: flex; gap: 12px; flex-wrap: wrap; align-items: end; margin: 12px 0; }
label { display: grid; gap: 4px; }
label.chk { display: flex; align-items: center; gap: 6px; }
input, select { padding: 8px; border: 1px solid #a8b7c8; border-radius: 6px; }
.scroll { overflow: auto; margin: 16px 0; }
table { border-collapse: collapse; width: 100%; }
th, td { padding: 10px; text-align: left; border-bottom: 1px solid #dee6ef; }
th { background: #edf5fc; }
.actions { display: flex; gap: 6px; flex-wrap: wrap; }
.thumb { width: 32px; height: 32px; border-radius: 50%; object-fit: cover; }
.avatar-btn { background: none; border: none; padding: 0; cursor: pointer; }
.pager { display: flex; gap: 12px; align-items: center; }
.modal-backdrop { position: fixed; inset: 0; background: rgba(0, 0, 0, 0.55); display: grid; place-items: center; z-index: 50; }
.modal-box { background: #fff; padding: 20px; border-radius: 10px; display: flex; flex-direction: column; gap: 12px; align-items: center; position: relative; }
.large-avatar { max-width: 360px; max-height: 360px; border-radius: 8px; }
.close-x { position: absolute; top: 8px; right: 10px; }
</style>
