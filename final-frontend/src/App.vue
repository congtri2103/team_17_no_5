<script setup>
import { onMounted, ref } from 'vue'
import { ApiError, apiRequest, setCsrfToken } from './services/api.js'

const checkingSession = ref(true)
const busy = ref(false)
const currentUser = ref(null)

const companyCode = ref('')
const username = ref('')
const password = ref('')
const errorMessage = ref('')
const fieldErrors = ref({})

async function restoreSession() {
  checkingSession.value = true
  try {
    const data = await apiRequest('/app/controller/auth.php')
    currentUser.value = data
    setCsrfToken(data?.csrf_token ?? null)
  } catch {
    currentUser.value = null
    setCsrfToken(null)
  } finally {
    checkingSession.value = false
  }
}

async function handleLogin() {
  busy.value = true
  errorMessage.value = ''
  fieldErrors.value = {}
  const submittedPassword = password.value
  password.value = ''

  try {
    const data = await apiRequest('/app/controller/auth.php?action=login', {
      method: 'POST',
      body: {
        company_code: companyCode.value.trim(),
        username: username.value.trim(),
        password: submittedPassword,
      },
    })
    currentUser.value = data
    setCsrfToken(data?.csrf_token ?? null)
  } catch (err) {
    if (err instanceof ApiError) {
      errorMessage.value = err.message
      fieldErrors.value = err.errors || {}
    } else {
      errorMessage.value = err?.message || 'Đăng nhập thất bại.'
    }
  } finally {
    busy.value = false
  }
}

async function handleLogout() {
  busy.value = true
  errorMessage.value = ''
  try {
    await apiRequest('/app/controller/auth.php?action=logout', { method: 'POST' })
  } finally {
    currentUser.value = null
    setCsrfToken(null)
    password.value = ''
    busy.value = false
  }
}

onMounted(() => {
  restoreSession()
})
</script>

<template>
  <main>
    <p class="eyebrow">NHÓM 17 · ĐỀ NO5 HRM</p>

    <section v-if="checkingSession" class="panel">
      <p role="status">Đang kiểm tra phiên đăng nhập…</p>
    </section>

    <section v-else-if="!currentUser" class="panel" aria-labelledby="login-title">
      <h1 id="login-title">Đăng nhập hệ thống HRM</h1>
      <p class="intro">Dùng chung cho Admin, HR và Nhân viên. Admin/HR bỏ trống ô Mã công ty.</p>

      <p v-if="errorMessage" class="error" role="alert">{{ errorMessage }}</p>

      <form class="login-form" @submit.prevent="handleLogin" novalidate>
        <div class="field">
          <label for="company_code">Mã công ty (dành cho Nhân viên)</label>
          <input
            id="company_code"
            v-model="companyCode"
            type="text"
            autocomplete="organization"
            placeholder="Ví dụ: techviet hoặc novasoft"
            :disabled="busy"
          />
        </div>

        <div class="field">
          <label for="username">Tài khoản (Email hoặc Login ID)</label>
          <input
            id="username"
            v-model="username"
            type="text"
            autocomplete="username"
            placeholder="admin001 hoặc email"
            :disabled="busy"
          />
          <p v-if="fieldErrors.username" class="error">{{ fieldErrors.username }}</p>
        </div>

        <div class="field">
          <label for="password">Mật khẩu</label>
          <input
            id="password"
            v-model="password"
            type="password"
            autocomplete="current-password"
            :disabled="busy"
          />
          <p v-if="fieldErrors.password" class="error">{{ fieldErrors.password }}</p>
        </div>

        <button type="submit" :disabled="busy">
          {{ busy ? 'Đang đăng nhập…' : 'Đăng nhập' }}
        </button>
      </form>
    </section>

    <section v-else class="panel" aria-labelledby="home-title">
      <div class="home-header">
        <div>
          <h1 id="home-title">
            {{
              currentUser.role === 'admin'
                ? 'Trang chủ Admin'
                : currentUser.role === 'hr'
                  ? 'Trang chủ HR'
                  : 'Trang chủ Nhân viên'
            }}
          </h1>
          <p class="intro">
            Xin chào <strong>{{ currentUser.name }}</strong>
            <span v-if="currentUser.company_name"> · {{ currentUser.company_name }} ({{ currentUser.company_code }})</span>
          </p>
        </div>
        <button type="button" :disabled="busy" @click="handleLogout">
          {{ busy ? 'Đang xử lý…' : 'Đăng xuất' }}
        </button>
      </div>

      <div v-if="currentUser.role === 'admin'" class="role-box">
        <h2>Khu vực Quản trị hệ thống</h2>
        <p>Tài khoản: <code>{{ currentUser.login_id }}</code></p>
        <p>Chức năng: Quản lý tài khoản công ty (No2).</p>
      </div>

      <div v-else-if="currentUser.role === 'hr'" class="role-box">
        <h2>Khu vực Quản trị nhân sự (HR)</h2>
        <p>Email: <code>{{ currentUser.email }}</code></p>
        <p>Chức năng: Cấu hình công ty, Phòng ban, Nhân viên, Bảng công, Duyệt nghỉ phép.</p>
      </div>

      <div v-else class="role-box">
        <h2>Khu vực Nhân viên</h2>
        <p>Mã NV: <code>{{ currentUser.code }}</code> · Email: <code>{{ currentUser.email }}</code></p>
        <p>Chức năng: Chấm công, Đơn nghỉ của tôi, Hồ sơ cá nhân.</p>
      </div>
    </section>
  </main>
</template>
