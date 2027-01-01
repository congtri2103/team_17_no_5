<script setup>
import { ref } from 'vue'
import { ApiError, apiRequest } from '../services/api.js'

const emit = defineEmits(['go-login'])

const email = ref('')
const busy = ref(false)
const successMessage = ref('')
const errorMessage = ref('')
const fieldError = ref('')

async function handleSubmit() {
  errorMessage.value = ''
  fieldError.value = ''
  successMessage.value = ''

  const trimmed = email.value.trim()
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmed)) {
    fieldError.value = 'Vui lòng nhập đúng định dạng email.'
    return
  }

  busy.value = true
  try {
    await apiRequest('/app/controller/forgot_password.php', {
      method: 'POST',
      body: { email: trimmed },
    })
    successMessage.value =
      'Nếu email hợp lệ và đang hoạt động, yêu cầu đặt lại mật khẩu đã được ghi nhận. Quản trị viên sẽ xử lý và gửi mật khẩu mới qua email của bạn.'
  } catch (err) {
    if (err instanceof ApiError) {
      errorMessage.value = err.message
      fieldError.value = err.errors?.email || ''
    } else {
      errorMessage.value = err?.message || 'Không thể gửi yêu cầu.'
    }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <section class="panel" aria-labelledby="forgot-title">
    <h1 id="forgot-title">Quên mật khẩu (Dành cho HR)</h1>
    <p class="intro">
      Nhập email tài khoản HR để gửi yêu cầu cấp lại mật khẩu tới Quản trị viên.
      Nhân viên quên mật khẩu vui lòng liên hệ HR công ty mình.
    </p>

    <p v-if="successMessage" class="success" role="status">{{ successMessage }}</p>
    <p v-if="errorMessage" class="error" role="alert">{{ errorMessage }}</p>

    <form class="forgot-form" @submit.prevent="handleSubmit" novalidate>
      <div class="field">
        <label for="forgot-email">Email HR</label>
        <input
          id="forgot-email"
          v-model="email"
          type="email"
          autocomplete="email"
          maxlength="100"
          required
          :disabled="busy"
        />
        <p v-if="fieldError" class="error">{{ fieldError }}</p>
      </div>

      <div class="actions">
        <button type="submit" :disabled="busy">
          {{ busy ? 'Đang gửi…' : 'Gửi yêu cầu' }}
        </button>
        <a href="#/" @click.prevent="emit('go-login')">Quay lại đăng nhập</a>
      </div>
    </form>
  </section>
</template>

<style scoped>
.forgot-form { display: flex; flex-direction: column; gap: 14px; max-width: 480px; margin-top: 16px; }
.field { display: flex; flex-direction: column; gap: 6px; }
.field label { font-weight: 600; color: #17324d; }
.field input { width: 100%; box-sizing: border-box; padding: 10px 12px; border: 1px solid #8fa8be; border-radius: 6px; font: inherit; }
.actions { display: flex; gap: 16px; align-items: center; }
</style>
