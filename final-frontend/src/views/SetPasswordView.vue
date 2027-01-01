<script setup>
import { onMounted, ref } from 'vue'
import { ApiError, apiRequest } from '../services/api.js'

const emit = defineEmits(['go-login'])

const loading = ref(true)
const busy = ref(false)
const token = ref('')
const info = ref(null)
const loadError = ref('')
const errorMessage = ref('')
const fieldErrors = ref({})
const done = ref(false)

const password = ref('')
const confirmPassword = ref('')
const showPassword = ref(false)

function readToken() {
  const hash = window.location.hash || ''
  const qIndex = hash.indexOf('?')
  if (qIndex !== -1) {
    const t = new URLSearchParams(hash.slice(qIndex + 1)).get('token')
    if (t) return t
  }
  return new URLSearchParams(window.location.search).get('token') || ''
}

onMounted(async () => {
  token.value = readToken()
  if (!token.value) {
    loading.value = false
    loadError.value = 'Thiếu mã đặt mật khẩu trong đường dẫn.'
    return
  }
  try {
    info.value = await apiRequest('/app/controller/set_password.php', {
      query: { token: token.value },
    })
  } catch (err) {
    loadError.value = err?.message || 'Liên kết đặt mật khẩu không hợp lệ.'
  } finally {
    loading.value = false
  }
})

function validate() {
  const errs = {}
  const pw = password.value
  if (pw.length < 8 || pw.length > 32 || !/[a-zA-Z]/.test(pw) || !/[0-9]/.test(pw)) {
    errs.password = 'Mật khẩu phải dài 8–32 ký tự, gồm ít nhất 1 chữ cái và 1 chữ số.'
  }
  if (confirmPassword.value !== pw) {
    errs.confirm_password = 'Mật khẩu xác nhận không khớp.'
  }
  fieldErrors.value = errs
  return Object.keys(errs).length === 0
}

async function handleSubmit() {
  errorMessage.value = ''
  if (!validate()) return
  busy.value = true
  try {
    await apiRequest('/app/controller/set_password.php', {
      method: 'POST',
      body: {
        token: token.value,
        password: password.value,
        confirm_password: confirmPassword.value,
      },
    })
    password.value = ''
    confirmPassword.value = ''
    done.value = true
  } catch (err) {
    if (err instanceof ApiError) {
      errorMessage.value = err.message
      fieldErrors.value = err.errors || {}
    } else {
      errorMessage.value = err?.message || 'Không thể lưu mật khẩu.'
    }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <section class="panel" aria-labelledby="set-pw-title">
    <h1 id="set-pw-title">Đặt mật khẩu nhân viên</h1>

    <p v-if="loading" role="status">Đang kiểm tra liên kết…</p>

    <div v-else-if="loadError">
      <p class="error" role="alert">{{ loadError }}</p>
      <button type="button" @click="emit('go-login')">Về trang đăng nhập</button>
    </div>

    <div v-else-if="done">
      <p class="success" role="status">Đặt mật khẩu thành công!</p>
      <p>
        Bạn có thể đăng nhập bằng <strong>Mã công ty</strong> (<code>{{ info.company_code }}</code>),
        <strong>Email</strong> (<code>{{ info.email }}</code>) và mật khẩu vừa đặt.
      </p>
      <button type="button" @click="emit('go-login', { company_code: info.company_code, email: info.email })">
        Đến trang đăng nhập
      </button>
    </div>

    <div v-else-if="info">
      <div class="info-box">
        <p><strong>Công ty:</strong> {{ info.company_name }} (<code>{{ info.company_code }}</code>)</p>
        <p><strong>Nhân viên:</strong> {{ info.name }}</p>
        <p><strong>Email:</strong> {{ info.email }}</p>
      </div>

      <p v-if="errorMessage" class="error" role="alert">{{ errorMessage }}</p>

      <form class="pw-form" @submit.prevent="handleSubmit" novalidate>
        <div class="field">
          <label for="new-password">Mật khẩu mới (8–32 ký tự, gồm chữ cái và chữ số)</label>
          <div class="pw-row">
            <input
              id="new-password"
              v-model="password"
              :type="showPassword ? 'text' : 'password'"
              maxlength="32"
              required
              :disabled="busy"
            />
            <button type="button" @click="showPassword = !showPassword">
              {{ showPassword ? 'Ẩn' : 'Hiện' }}
            </button>
          </div>
          <p v-if="fieldErrors.password" class="error">{{ fieldErrors.password }}</p>
        </div>

        <div class="field">
          <label for="confirm-password">Xác nhận mật khẩu mới</label>
          <input
            id="confirm-password"
            v-model="confirmPassword"
            :type="showPassword ? 'text' : 'password'"
            maxlength="32"
            required
            :disabled="busy"
          />
          <p v-if="fieldErrors.confirm_password" class="error">{{ fieldErrors.confirm_password }}</p>
        </div>

        <button type="submit" :disabled="busy">
          {{ busy ? 'Đang lưu…' : 'Lưu mật khẩu' }}
        </button>
      </form>
    </div>
  </section>
</template>

<style scoped>
.info-box { padding: 14px; background: #f5f9fc; border: 1px solid #d5e6f3; border-radius: 8px; margin-bottom: 16px; }
.info-box p { margin: 4px 0; }
.pw-form { display: flex; flex-direction: column; gap: 14px; max-width: 480px; }
.field { display: flex; flex-direction: column; gap: 6px; }
.field label { font-weight: 600; color: #17324d; }
.field input { width: 100%; box-sizing: border-box; padding: 10px 12px; border: 1px solid #8fa8be; border-radius: 6px; font: inherit; }
.pw-row { display: flex; gap: 8px; }
</style>
