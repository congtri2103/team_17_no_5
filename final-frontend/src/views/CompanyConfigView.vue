<script setup>
import { onMounted, ref } from 'vue'
import { ApiError, apiRequest } from '../services/api.js'
import { WEEKDAYS, splitErrors, summaryRows, toForm, toPayload } from './companyConfig.js'

const emit = defineEmits(['session-lost', 'saved', 'go-home'])

const ENDPOINT = '/app/controller/company_config.php'

// 401/403 = hết phiên, HR bị khóa hoặc sai quyền: báo cho khung ứng dụng đưa về đăng nhập.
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
const form = ref(toForm(null))
const confirmed = ref(null)
const fieldErrors = ref({})
const formError = ref('')
const busy = ref(false)

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const data = await apiRequest(ENDPOINT)
    if (!data || typeof data.name !== 'string' || !Array.isArray(data.work_days)) {
      throw new ApiError('API cấu hình công ty trả về dữ liệu không đúng cấu trúc.', 200)
    }
    form.value = toForm(data)
  } catch (err) {
    if (sessionLost(err)) return
    loadError.value = err?.message || 'Không tải được cấu hình công ty.'
  } finally {
    loading.value = false
  }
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

async function confirm() {
  busy.value = true
  fieldErrors.value = {}
  formError.value = ''
  try {
    const data = await apiRequest(ENDPOINT, { method: 'POST', body: toPayload(form.value, 'confirm') })
    confirmed.value = { ...data, work_days: data.work_days }
    step.value = 'confirm'
  } catch (err) {
    if (sessionLost(err)) return
    showErrors(err, 'Không kiểm tra được cấu hình.')
  } finally {
    busy.value = false
  }
}

function back() {
  // Sửa lại: quay về bước NHẬP và giữ các giá trị đã nhập.
  step.value = 'input'
  formError.value = ''
}

async function save() {
  busy.value = true
  formError.value = ''
  try {
    const saved = await apiRequest(ENDPOINT, { method: 'POST', body: toPayload(form.value, 'save') })
    form.value = toForm(saved)
    step.value = 'done'
    emit('saved', saved?.name ?? '')
  } catch (err) {
    if (sessionLost(err)) return
    // Server kiểm tra lại trước khi lưu: lỗi quay về bước NHẬP, giữ giá trị đã nhập.
    step.value = 'input'
    showErrors(err, 'Không lưu được cấu hình công ty.')
  } finally {
    busy.value = false
  }
}

onMounted(load)
</script>

<template>
  <section class="company-config" aria-labelledby="cfg-title">
    <h1 id="cfg-title">Công ty &gt; Cấu hình</h1>

    <p v-if="loading" role="status" class="state">Đang tải cấu hình công ty…</p>
    <div v-else-if="loadError" class="state" role="alert">
      <p class="field-error">{{ loadError }}</p>
      <button type="button" @click="load">Thử lại</button>
    </div>

    <template v-else-if="step === 'done'">
      <p class="success" role="status">Bạn đã cập nhật thành công cấu hình công ty.</p>
      <button type="button" @click="emit('go-home')">Trở về trang chủ</button>
    </template>

    <template v-else-if="step === 'confirm'">
      <h2>Xác nhận thông tin</h2>
      <dl class="summary">
        <template v-for="[label, value] in summaryRows(confirmed)" :key="label">
          <dt>{{ label }}</dt>
          <dd>{{ value }}</dd>
        </template>
      </dl>
      <p v-if="formError" class="field-error" role="alert">{{ formError }}</p>
      <div class="actions">
        <button type="button" class="secondary" :disabled="busy" @click="back">Sửa lại</button>
        <button type="button" :disabled="busy" @click="save">{{ busy ? 'Đang lưu…' : 'Cập nhật' }}</button>
      </div>
    </template>

    <form v-else class="cfg-form" novalidate @submit.prevent="confirm">
      <p v-if="formError" class="field-error" role="alert">{{ formError }}</p>

      <div class="field">
        <label for="cfg-code">Mã công ty</label>
        <output id="cfg-code" class="readonly">{{ form.code }}</output>
        <p class="hint">Chỉ hiển thị: nhân viên dùng mã này để đăng nhập, không sửa được.</p>
      </div>

      <div class="field">
        <label for="cfg-name">Tên công ty <span class="req">*</span></label>
        <input id="cfg-name" v-model="form.name" type="text" maxlength="100" autocomplete="off"
          :aria-invalid="!!fieldErrors.name" :aria-describedby="fieldErrors.name ? 'cfg-name-err' : undefined" />
        <p v-if="fieldErrors.name" id="cfg-name-err" class="field-error" role="alert">{{ fieldErrors.name }}</p>
      </div>

      <div class="grid">
        <div class="field">
          <label for="cfg-start">Giờ bắt đầu làm <span class="req">*</span></label>
          <input id="cfg-start" v-model="form.work_start" type="time" :aria-invalid="!!fieldErrors.work_start"
            :aria-describedby="fieldErrors.work_start ? 'cfg-start-err' : undefined" />
          <p v-if="fieldErrors.work_start" id="cfg-start-err" class="field-error" role="alert">{{ fieldErrors.work_start }}</p>
        </div>
        <div class="field">
          <label for="cfg-end">Giờ kết thúc <span class="req">*</span></label>
          <input id="cfg-end" v-model="form.work_end" type="time" :aria-invalid="!!fieldErrors.work_end"
            :aria-describedby="fieldErrors.work_end ? 'cfg-end-err' : undefined" />
          <p v-if="fieldErrors.work_end" id="cfg-end-err" class="field-error" role="alert">{{ fieldErrors.work_end }}</p>
        </div>
        <div class="field">
          <label for="cfg-bstart">Nghỉ trưa từ</label>
          <input id="cfg-bstart" v-model="form.break_start" type="time" :aria-invalid="!!fieldErrors.break_start"
            :aria-describedby="fieldErrors.break_start ? 'cfg-bstart-err' : undefined" />
          <p v-if="fieldErrors.break_start" id="cfg-bstart-err" class="field-error" role="alert">{{ fieldErrors.break_start }}</p>
        </div>
        <div class="field">
          <label for="cfg-bend">Nghỉ trưa đến</label>
          <input id="cfg-bend" v-model="form.break_end" type="time" :aria-invalid="!!fieldErrors.break_end"
            :aria-describedby="fieldErrors.break_end ? 'cfg-bend-err' : undefined" />
          <p v-if="fieldErrors.break_end" id="cfg-bend-err" class="field-error" role="alert">{{ fieldErrors.break_end }}</p>
        </div>
      </div>
      <p class="hint">Để trống cả hai ô nghỉ trưa nếu công ty không nghỉ trưa.</p>

      <div class="field">
        <label for="cfg-late">Số phút cho phép đi muộn <span class="req">*</span></label>
        <input id="cfg-late" v-model="form.late_grace_minutes" type="number" min="0" max="60" step="1" inputmode="numeric"
          :aria-invalid="!!fieldErrors.late_grace_minutes" :aria-describedby="fieldErrors.late_grace_minutes ? 'cfg-late-err' : 'cfg-late-hint'" />
        <p id="cfg-late-hint" class="hint">Check-in trước hoặc bằng giờ bắt đầu cộng số phút này thì không tính đi muộn.</p>
        <p v-if="fieldErrors.late_grace_minutes" id="cfg-late-err" class="field-error" role="alert">{{ fieldErrors.late_grace_minutes }}</p>
      </div>

      <fieldset class="field days" :aria-describedby="fieldErrors.work_days ? 'cfg-days-err' : undefined">
        <legend>Ngày làm việc <span class="req">*</span></legend>
        <label v-for="day in WEEKDAYS" :key="day.value" class="day">
          <input v-model="form.work_days" type="checkbox" :value="day.value" /> {{ day.label }}
        </label>
        <p v-if="fieldErrors.work_days" id="cfg-days-err" class="field-error" role="alert">{{ fieldErrors.work_days }}</p>
      </fieldset>

      <div class="field">
        <label for="cfg-leave">Số ngày phép năm mặc định <span class="req">*</span></label>
        <input id="cfg-leave" v-model="form.annual_leave_days" type="number" min="0" max="30" step="0.5" inputmode="decimal"
          :aria-invalid="!!fieldErrors.annual_leave_days" :aria-describedby="fieldErrors.annual_leave_days ? 'cfg-leave-err' : 'cfg-leave-hint'" />
        <p id="cfg-leave-hint" class="hint">Áp dụng cho nhân viên tạo mới; phép riêng của nhân viên hiện có không bị đổi.</p>
        <p v-if="fieldErrors.annual_leave_days" id="cfg-leave-err" class="field-error" role="alert">{{ fieldErrors.annual_leave_days }}</p>
      </div>

      <p class="hint">Thay đổi chỉ áp dụng cho lần chấm công từ thời điểm lưu; số phút muộn/sớm của các ngày cũ không tính lại.</p>
      <div class="actions">
        <button type="submit" :disabled="busy">{{ busy ? 'Đang kiểm tra…' : 'Xác nhận' }}</button>
      </div>
    </form>
  </section>
</template>

<style scoped>
.company-config { margin-top: 32px; padding: 30px; border: 1px solid #bfe0f7; border-radius: 12px; background: #fff; }
.cfg-form { max-width: 640px; }
.grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0 16px; }
input[type='text'], input[type='time'], input[type='number'] { font: inherit; padding: 9px 11px; border: 1px solid #9fc3de; border-radius: 6px; background: #fff; color: inherit; max-width: 100%; }
input:focus-visible { outline: 3px solid #17324d; outline-offset: 1px; }
input[aria-invalid='true'] { border-color: #9b2525; }
.field { display: grid; gap: 6px; margin-bottom: 14px; border: 0; padding: 0; }
.field label, .field legend { font-weight: 600; }
.readonly { display: inline-block; padding: 9px 11px; background: #eef5fb; border-radius: 6px; font-family: monospace; }
.days { display: flex; flex-wrap: wrap; gap: 6px 16px; align-items: center; }
.days legend { width: 100%; padding: 0; }
.day { font-weight: 400; display: inline-flex; gap: 6px; align-items: center; }
.req { color: #9b2525; }
.field-error { margin: 0; color: #9b2525; font-size: 14px; line-height: 1.4; }
.hint { margin: 0 0 12px; color: #526e84; font-size: 14px; line-height: 1.4; }
.success { color: #1f6b3b; font-weight: 600; }
.summary { display: grid; grid-template-columns: max-content 1fr; gap: 8px 20px; margin: 16px 0; }
.summary dt { font-weight: 600; }
.summary dd { margin: 0; }
.actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 8px; }
.state { margin: 18px 0; }
button { width: auto; }
button.secondary { color: #17324d; background: #e2eef8; }
button.secondary:hover { background: #cfe3f3; }
@media (max-width: 520px) { .company-config { padding: 18px; } .summary { grid-template-columns: 1fr; } }
</style>
