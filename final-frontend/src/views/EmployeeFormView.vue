<script setup>
import { computed, onMounted, ref } from 'vue'
import { ApiError, apiRequest, assetUrl } from '../services/api.js'
import { buildAvatarForm, validateAvatarFile } from '../services/avatarFile.js'
import { emptyForm, formFromEmployee, resendLabel, splitErrors, summaryRows, toFields } from './employeeForm.js'

// employeeId rỗng = thêm mới (No9); có giá trị = sửa (No10).
const props = defineProps({ employeeId: { type: String, default: '' } })
const emit = defineEmits(['session-lost', 'go-list', 'go-home'])

const ENDPOINT = '/app/controller/employee_form.php'
const editing = computed(() => props.employeeId !== '')
const operation = computed(() => (editing.value ? 'update' : 'create'))

function sessionLost(err) {
  if (err instanceof ApiError && (err.status === 401 || err.status === 403)) {
    emit('session-lost')
    return true
  }
  return false
}

// step: input (NHẬP) -> confirm (XÁC NHẬN) -> done (HOÀN TẤT)
const step = ref('input')
const loading = ref(true)
const loadError = ref('')
const options = ref(null)
const form = ref(emptyForm())
const avatarFile = ref(null)
const avatarInput = ref(null)
const fieldErrors = ref({})
const formError = ref('')
const busy = ref(false)
const result = ref(null)
const loaded = ref(null) // bản ghi đang sửa, đọc từ DB
const resendAsk = ref(false)
const resendNotice = ref('')
const resendError = ref('')

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    options.value = await apiRequest(ENDPOINT, { query: { resource: 'options' } })
    if (editing.value) {
      loaded.value = await apiRequest(ENDPOINT, { query: { id: props.employeeId } })
      form.value = formFromEmployee(loaded.value)
    } else {
      form.value = emptyForm(options.value.default_leave_days)
    }
  } catch (err) {
    if (sessionLost(err)) return
    if (err instanceof ApiError && err.status === 404) {
      // ID không tồn tại (hoặc thuộc công ty khác): quay về màn tìm kiếm.
      emit('go-list')
      return
    }
    loadError.value = err?.message || 'Không tải được dữ liệu nhân viên.'
  } finally {
    loading.value = false
  }
}

function pickAvatar(event) {
  const file = event.target.files?.[0] ?? null
  const message = validateAvatarFile(file, 'employee')
  if (message) {
    avatarFile.value = null
    event.target.value = ''
    fieldErrors.value = { ...fieldErrors.value, avatar: message }
    return
  }
  const { avatar, ...rest } = fieldErrors.value
  fieldErrors.value = rest
  avatarFile.value = file
}

function showErrors(err, fallback) {
  if (err instanceof ApiError && err.status === 422) {
    const { byField, general } = splitErrors(err.errors)
    fieldErrors.value = byField
    formError.value = general[0] || (Object.keys(byField).length ? '' : err.message)
  } else {
    formError.value = err?.message || fallback
  }
}

function submit(action) {
  const fields = toFields(form.value, { operation: operation.value, action, id: editing.value ? props.employeeId : null })
  return apiRequest(ENDPOINT, { method: 'POST', body: buildAvatarForm(fields, avatarFile.value) })
}

async function confirm() {
  busy.value = true
  fieldErrors.value = {}
  formError.value = ''
  try {
    await submit('confirm')
    step.value = 'confirm'
  } catch (err) {
    if (sessionLost(err)) return
    showErrors(err, 'Không kiểm tra được dữ liệu.')
  } finally {
    busy.value = false
  }
}

async function save() {
  busy.value = true
  formError.value = ''
  try {
    const data = await submit('save')
    result.value = data
    step.value = 'done'
    if (editing.value) loaded.value = null
  } catch (err) {
    if (sessionLost(err)) return
    // Lỗi theo ô (ví dụ trùng email do người khác vừa tạo): quay về bước nhập, giữ giá trị đã nhập.
    if (err instanceof ApiError && err.status === 422) {
      step.value = 'input'
      showErrors(err, 'Không lưu được nhân viên.')
    } else if (err instanceof ApiError && err.status === 404) {
      emit('go-list')
    } else {
      formError.value = err?.message || 'Không lưu được nhân viên.'
    }
  } finally {
    busy.value = false
  }
}

function back() {
  step.value = 'input'
}

async function resend() {
  busy.value = true
  resendError.value = ''
  resendNotice.value = ''
  try {
    const fields = { operation: 'resend', id: props.employeeId }
    const data = await apiRequest(ENDPOINT, { method: 'POST', body: buildAvatarForm(fields, null) })
    resendAsk.value = false
    resendNotice.value = `Đã gửi email tới ${loaded.value?.email ?? form.value.email}.`
    if (loaded.value && data) loaded.value = { ...loaded.value, has_password: !!data.has_password }
  } catch (err) {
    if (sessionLost(err)) return
    resendAsk.value = false
    resendError.value = err?.message || 'Không gửi được email. Hãy thử lại.'
  } finally {
    busy.value = false
  }
}

const rows = computed(() => summaryRows(form.value, options.value, {
  avatarName: avatarFile.value?.name ?? '', operation: operation.value,
}))
const canResend = computed(() => editing.value && loaded.value && loaded.value.status === 1)
const toggleSkill = (code, on) => {
  const rest = form.value.skills.filter((c) => c !== code)
  form.value.skills = on ? [...rest, code] : rest
}

onMounted(load)
</script>

<template>
  <section class="employee-form" aria-labelledby="ef-title">
    <h1 id="ef-title">{{ editing ? 'Nhân viên > Sửa' : 'Nhân viên > Đăng ký' }}</h1>

    <p v-if="loading" role="status" class="state">Đang tải dữ liệu…</p>
    <div v-else-if="loadError" class="state error" role="alert">
      <p>{{ loadError }}</p>
      <button type="button" @click="load">Thử lại</button>
    </div>

    <template v-else>
      <!-- 1) NHẬP THÔNG TIN -->
      <form v-if="step === 'input'" novalidate @submit.prevent="confirm">
        <h2>Nhập thông tin</h2>
        <p v-if="formError" class="error" role="alert">{{ formError }}</p>

        <div class="field">
          <label for="ef-code">Mã nhân viên<span v-if="editing" class="req"> *</span></label>
          <input id="ef-code" v-model="form.code" type="text" maxlength="40" autocomplete="off"
                 :placeholder="editing ? '' : 'Để trống: tự sinh NV + 4 chữ số'" :aria-invalid="!!fieldErrors.code" />
          <p v-if="fieldErrors.code" class="field-error">{{ fieldErrors.code }}</p>
        </div>
        <div class="field">
          <label for="ef-name">Họ và tên <span class="req">*</span></label>
          <input id="ef-name" v-model="form.name" type="text" autocomplete="off" :aria-invalid="!!fieldErrors.name" />
          <p v-if="fieldErrors.name" class="field-error">{{ fieldErrors.name }}</p>
        </div>
        <div class="field">
          <label for="ef-email">Email đăng nhập <span class="req">*</span></label>
          <input id="ef-email" v-model="form.email" type="text" autocomplete="off" :aria-invalid="!!fieldErrors.email" />
          <p v-if="fieldErrors.email" class="field-error">{{ fieldErrors.email }}</p>
          <p class="hint">Nhân viên đăng nhập bằng mã công ty ({{ options.company.code }}) và email này.</p>
        </div>
        <div class="field">
          <label for="ef-phone">Số điện thoại</label>
          <input id="ef-phone" v-model="form.phone" type="text" inputmode="tel" autocomplete="off" :aria-invalid="!!fieldErrors.phone" />
          <p v-if="fieldErrors.phone" class="field-error">{{ fieldErrors.phone }}</p>
        </div>
        <div class="field">
          <label for="ef-birthday">Ngày sinh</label>
          <input id="ef-birthday" v-model="form.birthday" type="date" :aria-invalid="!!fieldErrors.birthday" />
          <p v-if="fieldErrors.birthday" class="field-error">{{ fieldErrors.birthday }}</p>
        </div>
        <fieldset class="field">
          <legend>Giới tính <span class="req">*</span></legend>
          <label v-for="g in options.genders" :key="g.id" class="check">
            <input v-model="form.gender" type="radio" name="gender" :value="String(g.id)" /> {{ g.name }}
          </label>
          <p v-if="fieldErrors.gender" class="field-error">{{ fieldErrors.gender }}</p>
        </fieldset>
        <div class="field">
          <label for="ef-avatar">Ảnh đại diện</label>
          <img v-if="loaded?.avatar_url" :src="assetUrl(loaded.avatar_url)" width="72" height="72" alt="Ảnh hiện tại" style="object-fit:cover;border-radius:50%">
          <input id="ef-avatar" ref="avatarInput" type="file" accept=".jpg,.jpeg,.png,image/jpeg,image/png" @change="pickAvatar" />
          <p class="hint">jpg, jpeg, png; tối đa 2MB.{{ editing ? ' Không chọn ảnh mới thì giữ ảnh hiện tại.' : '' }}</p>
          <p v-if="fieldErrors.avatar" class="field-error">{{ fieldErrors.avatar }}</p>
        </div>
        <div class="field">
          <label for="ef-dept">Phòng ban <span class="req">*</span></label>
          <select id="ef-dept" v-model="form.department_id" :aria-invalid="!!fieldErrors.department_id">
            <option value="">— Chọn phòng ban —</option>
            <option v-for="d in options.departments" :key="d.id" :value="String(d.id)">{{ d.name }}</option>
          </select>
          <p v-if="fieldErrors.department_id" class="field-error">{{ fieldErrors.department_id }}</p>
        </div>
        <div class="field">
          <label for="ef-title-sel">Chức danh <span class="req">*</span></label>
          <select id="ef-title-sel" v-model="form.job_title" :aria-invalid="!!fieldErrors.job_title">
            <option value="">— Chọn chức danh —</option>
            <option v-for="t in options.job_titles" :key="t.id" :value="String(t.id)">{{ t.name }}</option>
          </select>
          <p v-if="fieldErrors.job_title" class="field-error">{{ fieldErrors.job_title }}</p>
        </div>
        <div class="field">
          <label for="ef-level">Cấp bậc <span class="req">*</span></label>
          <select id="ef-level" v-model="form.level" :aria-invalid="!!fieldErrors.level">
            <option value="">— Chọn cấp bậc —</option>
            <option v-for="l in options.levels" :key="l.id" :value="String(l.id)">{{ l.name }}</option>
          </select>
          <p v-if="fieldErrors.level" class="field-error">{{ fieldErrors.level }}</p>
        </div>
        <fieldset class="field">
          <legend>Kỹ năng</legend>
          <label v-for="s in options.skills" :key="s.code" class="check">
            <input type="checkbox" class="skill-check" :value="s.code" :checked="form.skills.includes(s.code)"
                   @change="toggleSkill(s.code, $event.target.checked)" /> {{ s.name }}
          </label>
          <p v-if="fieldErrors.skills" class="field-error">{{ fieldErrors.skills }}</p>
        </fieldset>
        <div class="field">
          <label for="ef-contract">Loại hợp đồng <span class="req">*</span></label>
          <select id="ef-contract" v-model="form.contract_type" :aria-invalid="!!fieldErrors.contract_type">
            <option value="">— Chọn loại hợp đồng —</option>
            <option v-for="c in options.contract_types" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
          </select>
          <p v-if="fieldErrors.contract_type" class="field-error">{{ fieldErrors.contract_type }}</p>
        </div>
        <div class="field">
          <label for="ef-join">Ngày vào làm <span class="req">*</span></label>
          <input id="ef-join" v-model="form.join_date" type="date" :aria-invalid="!!fieldErrors.join_date" />
          <p v-if="fieldErrors.join_date" class="field-error">{{ fieldErrors.join_date }}</p>
        </div>
        <div class="field">
          <label for="ef-leave">Số ngày phép / năm <span class="req">*</span></label>
          <input id="ef-leave" v-model="form.leave_days_per_year" type="number" min="0" max="30" step="0.5" inputmode="decimal"
                 :aria-invalid="!!fieldErrors.leave_days_per_year" />
          <p class="hint">Mặc định theo cấu hình công ty ({{ String(options.default_leave_days).replace('.', ',') }} ngày); có thể chỉnh.</p>
          <p v-if="fieldErrors.leave_days_per_year" class="field-error">{{ fieldErrors.leave_days_per_year }}</p>
        </div>

        <template v-if="editing">
          <fieldset class="field">
            <legend>Trạng thái <span class="req">*</span></legend>
            <label v-for="s in options.statuses" :key="s.id" class="check">
              <input v-model.number="form.status" type="radio" name="status" :value="s.id" /> {{ s.name }}
            </label>
            <p v-if="fieldErrors.status" class="field-error">{{ fieldErrors.status }}</p>
          </fieldset>
          <div class="field">
            <label for="ef-resign">Ngày nghỉ việc</label>
            <input id="ef-resign" v-model="form.resign_date" type="date" :disabled="form.status !== 2" :aria-invalid="!!fieldErrors.resign_date" />
            <p v-if="fieldErrors.resign_date" class="field-error">{{ fieldErrors.resign_date }}</p>
          </div>
        </template>

        <div class="actions">
          <button type="submit" :disabled="busy">{{ busy ? 'Đang kiểm tra…' : 'Xác nhận' }}</button>
          <button type="button" class="secondary" :disabled="busy" @click="emit('go-list')">Về danh sách</button>
        </div>

        <div v-if="canResend" class="resend">
          <p v-if="resendNotice" class="success" role="status">{{ resendNotice }}</p>
          <p v-if="resendError" class="error" role="alert">{{ resendError }}</p>
          <button v-if="!resendAsk" type="button" class="secondary resend-btn" :disabled="busy" @click="resendAsk = true; resendNotice = ''; resendError = ''">
            {{ resendLabel(loaded.has_password) }}
          </button>
          <div v-else class="confirm" role="alertdialog" aria-labelledby="ef-resend-q">
            <p id="ef-resend-q">Gửi email tới {{ loaded.email }}? Liên kết cũ sẽ hết hiệu lực.</p>
            <div class="actions">
              <button type="button" class="resend-ok" :disabled="busy" @click="resend">{{ busy ? 'Đang gửi…' : 'OK' }}</button>
              <button type="button" class="secondary" :disabled="busy" @click="resendAsk = false">Hủy</button>
            </div>
          </div>
        </div>
      </form>

      <!-- 2) XÁC NHẬN THÔNG TIN -->
      <section v-else-if="step === 'confirm'" aria-labelledby="ef-confirm">
        <h2 id="ef-confirm">Xác nhận thông tin</h2>
        <p v-if="formError" class="error" role="alert">{{ formError }}</p>
        <dl class="summary">
          <template v-for="[label, value] in rows" :key="label">
            <dt>{{ label }}</dt>
            <dd>{{ value }}</dd>
          </template>
        </dl>
        <div class="actions">
          <button type="button" :disabled="busy" @click="save">{{ busy ? 'Đang lưu…' : (editing ? 'Cập nhật' : 'Đăng ký') }}</button>
          <button type="button" class="secondary" :disabled="busy" @click="back">Sửa lại</button>
        </div>
      </section>

      <!-- 3) HOÀN TẤT -->
      <section v-else aria-labelledby="ef-done">
        <h2 id="ef-done">Hoàn tất</h2>
        <p class="success" role="status">
          {{ editing ? 'Bạn đã cập nhật thành công nhân viên.' : 'Bạn đã đăng ký thành công nhân viên.' }}
        </p>
        <p v-if="!editing && result && result.mail_sent === false" class="error" role="alert">
          Đã tạo nhân viên nhưng chưa gửi được email mời. Hãy bấm Gửi lại email ở màn hình Sửa.
        </p>
        <p v-else-if="!editing && result" role="status">Đã gửi email mời đặt mật khẩu tới {{ form.email }}. Mã nhân viên: {{ result.code }}.</p>
        <p v-if="editing && result && result.invite_invalidated" class="hint" role="status">
          Email đã đổi nên liên kết mời cũ không còn hiệu lực; hãy gửi lại email mời nếu nhân viên chưa đặt mật khẩu.
        </p>
        <div class="actions">
          <button type="button" @click="emit('go-home')">Trở về trang chủ</button>
          <button type="button" class="secondary" @click="emit('go-list')">Về danh sách nhân viên</button>
        </div>
      </section>
    </template>
  </section>
</template>

<style scoped>
.employee-form { margin-top: 32px; padding: 30px; border: 1px solid #bfe0f7; border-radius: 12px; background: #fff; max-width: 720px; }
.field { display: grid; gap: 6px; margin: 0 0 14px; padding: 0; border: 0; }
.field > label, legend { font-weight: 600; padding: 0; }
.req { color: #9b2525; }
.field-error { margin: 0; color: #9b2525; font-size: 14px; }
.hint { margin: 0; color: #526e84; font-size: 14px; }
.check { display: inline-flex; gap: 6px; align-items: center; margin-right: 14px; font-weight: 400; }
input, select { font: inherit; padding: 9px 11px; border: 1px solid #9fc3de; border-radius: 6px; background: #fff; color: inherit; max-width: 100%; }
input[type="checkbox"], input[type="radio"] { padding: 0; }
input:focus-visible, select:focus-visible { outline: 3px solid #17324d; outline-offset: 1px; }
input[aria-invalid="true"], select[aria-invalid="true"] { border-color: #9b2525; }
.actions { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-top: 16px; }
.resend { margin-top: 24px; padding-top: 16px; border-top: 1px solid #d7e8f5; }
.confirm { margin: 12px 0; padding: 14px 16px; border: 1px solid #bfe0f7; border-radius: 8px; background: #f6fbff; }
.summary { display: grid; grid-template-columns: 200px 1fr; gap: 8px 16px; }
.summary dt { font-weight: 600; }
.summary dd { margin: 0; overflow-wrap: anywhere; }
button { width: auto; }
button.secondary { color: #17324d; background: #e2eef8; }
button.secondary:hover { background: #cfe3f3; }
@media (max-width: 520px) { .employee-form { padding: 18px; } .summary { grid-template-columns: 1fr; } }
</style>
