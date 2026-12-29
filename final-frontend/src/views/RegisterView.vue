<script setup>
import { reactive, ref } from 'vue'
import { ApiError, apiRequest } from '../services/api.js'

const emit = defineEmits(['go-login'])

const step = ref(1)
const busy = ref(false)
const errorMessage = ref('')
const fieldErrors = ref({})
const avatarFile = ref(null)
const avatarPreviewUrl = ref('')

const form = reactive({
  company_name: '',
  company_code: '',
  name: '',
  email: '',
  password: '',
  confirm_password: '',
})

function onFileChange(event) {
  const file = event.target.files?.[0] || null
  avatarFile.value = file
  if (avatarPreviewUrl.value) {
    URL.revokeObjectURL(avatarPreviewUrl.value)
    avatarPreviewUrl.value = ''
  }
  if (file) {
    avatarPreviewUrl.value = URL.createObjectURL(file)
  }
}

function validateStep1() {
  const errs = {}
  if (!form.company_name.trim()) errs.company_name = 'Hãy nhập tên công ty.'
  if (!/^[a-z0-9-]{3,20}$/.test(form.company_code.trim())) {
    errs.company_code = 'Mã công ty gồm 3–20 ký tự chữ thường, số hoặc dấu gạch ngang.'
  }
  if (!form.name.trim()) errs.name = 'Hãy nhập tên hiển thị.'
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email.trim())) {
    errs.email = 'Email không đúng định dạng.'
  }
  const pw = form.password
  if (!pw) {
    errs.password = 'Hãy nhập mật khẩu.'
  } else if (pw.length < 8 || pw.length > 32) {
    errs.password = 'Mật khẩu từ 8 đến 32 ký tự.'
  } else if (!/[a-zA-Z]/.test(pw) || !/[0-9]/.test(pw)) {
    errs.password = 'Mật khẩu phải có cả chữ và số.'
  }
  if (!form.confirm_password) {
    errs.confirm_password = 'Hãy nhập lại mật khẩu.'
  } else if (form.confirm_password !== pw) {
    errs.confirm_password = 'Mật khẩu nhập lại không khớp.'
  }
  fieldErrors.value = errs
  return Object.keys(errs).length === 0
}

function goConfirm() {
  errorMessage.value = ''
  if (validateStep1()) {
    step.value = 2
  }
}

async function submitRegister() {
  busy.value = true
  errorMessage.value = ''
  fieldErrors.value = {}
  try {
    const fd = new FormData()
    fd.append('company_name', form.company_name.trim())
    fd.append('company_code', form.company_code.trim())
    fd.append('name', form.name.trim())
    fd.append('email', form.email.trim().toLowerCase())
    fd.append('password', form.password)
    fd.append('confirm_password', form.confirm_password)
    if (avatarFile.value) {
      fd.append('avatar', avatarFile.value)
    }

    await apiRequest('/app/controller/register.php', {
      method: 'POST',
      body: fd,
    })
    form.password = ''
    form.confirm_password = ''
    step.value = 3
  } catch (err) {
    if (err instanceof ApiError) {
      errorMessage.value = err.message
      fieldErrors.value = err.errors || {}
      if (err.status === 422) step.value = 1
    } else {
      errorMessage.value = err?.message || 'Đăng ký thất bại.'
    }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <section class="panel" aria-labelledby="register-title">
    <h1 id="register-title">Đăng ký công ty &amp; tài khoản HR</h1>
    <p class="intro">Bước {{ step }} / 3</p>

    <p v-if="errorMessage" class="error" role="alert">{{ errorMessage }}</p>

    <form v-if="step === 1" class="reg-form" @submit.prevent="goConfirm" novalidate>
      <div class="field">
        <label for="reg-company-name">Tên công ty</label>
        <input id="reg-company-name" v-model="form.company_name" type="text" maxlength="100" required />
        <p v-if="fieldErrors.company_name" class="error">{{ fieldErrors.company_name }}</p>
      </div>

      <div class="field">
        <label for="reg-company-code">Mã công ty (3–20 ký tự: a-z, 0-9, -)</label>
        <input id="reg-company-code" v-model="form.company_code" type="text" maxlength="20" required />
        <p v-if="fieldErrors.company_code" class="error">{{ fieldErrors.company_code }}</p>
      </div>

      <div class="field">
        <label for="reg-name">Tên hiển thị HR</label>
        <input id="reg-name" v-model="form.name" type="text" maxlength="50" required />
        <p v-if="fieldErrors.name" class="error">{{ fieldErrors.name }}</p>
      </div>

      <div class="field">
        <label for="reg-email">Email HR</label>
        <input id="reg-email" v-model="form.email" type="email" maxlength="100" required />
        <p v-if="fieldErrors.email" class="error">{{ fieldErrors.email }}</p>
      </div>

      <div class="field">
        <label for="reg-password">Mật khẩu (8–32 ký tự, gồm chữ và số)</label>
        <input id="reg-password" v-model="form.password" type="password" maxlength="32" required />
        <p v-if="fieldErrors.password" class="error">{{ fieldErrors.password }}</p>
      </div>

      <div class="field">
        <label for="reg-confirm">Nhập lại mật khẩu</label>
        <input id="reg-confirm" v-model="form.confirm_password" type="password" maxlength="32" required />
        <p v-if="fieldErrors.confirm_password" class="error">{{ fieldErrors.confirm_password }}</p>
      </div>

      <div class="field">
        <label for="reg-avatar">Ảnh đại diện (jpg, jpeg, png, gif ≤ 2MB)</label>
        <input id="reg-avatar" type="file" accept="image/jpeg,image/png,image/gif" @change="onFileChange" />
        <p v-if="fieldErrors.avatar" class="error">{{ fieldErrors.avatar }}</p>
      </div>

      <div class="actions">
        <button type="submit">Tiếp tục xác nhận</button>
        <a href="#/" @click.prevent="emit('go-login')">Quay lại đăng nhập</a>
      </div>
    </form>

    <div v-else-if="step === 2" class="confirm-box">
      <h2>Xác nhận thông tin đăng ký</h2>
      <ul>
        <li><strong>Tên công ty:</strong> {{ form.company_name }}</li>
        <li><strong>Mã công ty:</strong> <code>{{ form.company_code }}</code></li>
        <li><strong>Tên hiển thị HR:</strong> {{ form.name }}</li>
        <li><strong>Email HR:</strong> {{ form.email }}</li>
        <li v-if="avatarPreviewUrl">
          <strong>Ảnh đại diện:</strong>
          <div><img :src="avatarPreviewUrl" alt="Xem trước avatar" class="avatar-preview" /></div>
        </li>
      </ul>
      <div class="actions">
        <button type="button" :disabled="busy" @click="step = 1">Quay lại sửa</button>
        <button type="button" :disabled="busy" @click="submitRegister">
          {{ busy ? 'Đang gửi…' : 'Hoàn tất đăng ký' }}
        </button>
      </div>
    </div>

    <div v-else class="done-box">
      <h2>Đăng ký thành công!</h2>
      <p>
        Hệ thống đã gửi email kích hoạt tới <strong>{{ form.email }}</strong>.
        Vui lòng kiểm tra hộp thư và bấm liên kết trong vòng <strong>24 giờ</strong> để kích hoạt tài khoản.
      </p>
      <button type="button" @click="emit('go-login')">Về trang đăng nhập</button>
    </div>
  </section>
</template>

<style scoped>
.reg-form { display: flex; flex-direction: column; gap: 14px; margin-top: 16px; }
.field { display: flex; flex-direction: column; gap: 6px; }
.field label { font-weight: 600; color: #17324d; }
.field input { width: 100%; box-sizing: border-box; padding: 10px 12px; border: 1px solid #8fa8be; border-radius: 6px; font: inherit; }
.actions { display: flex; gap: 16px; align-items: center; margin-top: 8px; }
.avatar-preview { width: 64px; height: 64px; border-radius: 50%; object-fit: cover; margin-top: 6px; }
</style>
