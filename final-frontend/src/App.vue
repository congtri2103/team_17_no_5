<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { ApiError, apiRequest, setCsrfToken } from './services/api.js'
import AttendanceView from './views/AttendanceView.vue'
import DepartmentView from './views/DepartmentView.vue'
import EmployeeView from './views/EmployeeView.vue'

// Màn nghiệp vụ của HR mở bằng hash; chỉ hiển thị sau khi đã đăng nhập đúng vai trò HR.
const route = ref(window.location.hash)
const attendanceRoute = computed(() => route.value === '#/hr/attendances')
const departmentRoute = computed(() => route.value === '#/departments')
const syncRoute = () => { route.value = window.location.hash }
window.addEventListener('hashchange', syncRoute)
onBeforeUnmount(() => window.removeEventListener('hashchange', syncRoute))
const employeeRoute = computed(() => route.value === '#/employees')
const isHrRoute = () => currentUser.value?.role === 'hr' && (departmentRoute.value || employeeRoute.value)

const checkingSession = ref(true)
const busy = ref(false)
const currentUser = ref(null)

const companyCode = ref('')
const username = ref('')
const password = ref('')
const errorMessage = ref('')
const fieldErrors = ref({})

// Phiên/quyền bị thu hồi: bỏ bảng công và trở lại form đăng nhập của A.
function onAttendanceAuthRequired(status) {
  currentUser.value = null
  setCsrfToken(null)
  password.value = ''
  fieldErrors.value = {}
  errorMessage.value = status === 401
    ? 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'
    : 'Tài khoản không còn quyền xem bảng công. Vui lòng đăng nhập lại.'
  window.location.hash = '#/'
}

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
    currentUser.value = null
    setCsrfToken(null)
    password.value = ''
  } catch (err) {
    if (err instanceof ApiError && err.status === 401) {
      currentUser.value = null
      setCsrfToken(null)
      password.value = ''
      return
    }
    if (err instanceof ApiError && err.status === 403) {
      try {
        const data = await apiRequest('/app/controller/auth.php')
        currentUser.value = data
        setCsrfToken(data?.csrf_token ?? null)
      } catch (syncErr) {
        if (syncErr instanceof ApiError && syncErr.status === 401) {
          currentUser.value = null
          setCsrfToken(null)
          password.value = ''
          return
        }
      }
    }
    errorMessage.value = 'Đăng xuất chưa thành công, thử lại'
  } finally {
    busy.value = false
  }
}

// Màn nghiệp vụ nhận 401/403 (hết phiên, HR bị khóa): quay về form đăng nhập kèm thông báo.
function handleSessionLost() {
  currentUser.value = null
  setCsrfToken(null)
  password.value = ''
  errorMessage.value = 'Phiên làm việc đã kết thúc hoặc tài khoản đã bị khóa. Vui lòng đăng nhập lại.'
}

onMounted(() => {
  restoreSession()
})
</script>

<template>
  <nav v-if="!checkingSession && currentUser?.role === 'hr'" class="hr-nav" aria-label="Điều hướng HR">
    <a href="#/" :aria-current="!attendanceRoute && !departmentRoute && !employeeRoute ? 'page' : undefined">Trang chủ</a>
    <a href="#/departments" :aria-current="departmentRoute ? 'page' : undefined">Phòng ban</a>
    <a href="#/employees" :aria-current="employeeRoute ? 'page' : undefined">Nhân viên</a>
    <a href="#/hr/attendances" :aria-current="attendanceRoute ? 'page' : undefined">Bảng công</a>
    <button v-if="attendanceRoute || departmentRoute || employeeRoute" type="button" :disabled="busy" @click="handleLogout">
      {{ busy ? 'Đang xử lý…' : 'Đăng xuất' }}
    </button>
  </nav>
  <p v-if="!checkingSession && currentUser?.role === 'hr' && attendanceRoute && errorMessage" class="attendance-auth-error error" role="alert">{{ errorMessage }}</p>
  <AttendanceView
    v-if="!checkingSession && currentUser?.role === 'hr' && attendanceRoute"
    @auth-required="onAttendanceAuthRequired"
  />
  <main v-else>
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

    <template v-else-if="isHrRoute()">
      <p v-if="errorMessage" class="error" role="alert">{{ errorMessage }}</p>
      <DepartmentView v-if="departmentRoute" @session-lost="handleSessionLost" />
      <EmployeeView v-else @session-lost="handleSessionLost" />
    </template>

    <section v-else class="panel" aria-labelledby="home-title">
      <p v-if="attendanceRoute && currentUser.role !== 'hr'" class="error" role="alert">Bảng công chỉ dành cho HR. Bạn vẫn có thể sử dụng trang chủ của mình.</p>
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

      <p v-if="errorMessage" class="error" role="alert">{{ errorMessage }}</p>

      <div v-if="currentUser.role === 'admin'" class="role-box">
        <h2>Khu vực Quản trị hệ thống</h2>
        <p>Tài khoản: <code>{{ currentUser.login_id }}</code></p>
        <p>Chức năng: Quản lý tài khoản công ty (No2).</p>
      </div>

      <div v-else-if="currentUser.role === 'hr'" class="role-box">
        <h2>Khu vực Quản trị nhân sự (HR)</h2>
        <p>Email: <code>{{ currentUser.email }}</code></p>
        <p>Chức năng: Cấu hình công ty, Phòng ban, Nhân viên, Bảng công, Duyệt nghỉ phép.</p>
        <p><a href="#/departments">Mở màn Phòng ban</a> · <a href="#/employees">Mở màn Nhân viên</a></p>
      </div>

      <div v-else class="role-box">
        <h2>Khu vực Nhân viên</h2>
        <p>Mã NV: <code>{{ currentUser.code }}</code> · Email: <code>{{ currentUser.email }}</code></p>
        <p>Chức năng: Chấm công, Đơn nghỉ của tôi, Hồ sơ cá nhân.</p>
      </div>
    </section>
  </main>
</template>

<style scoped>
.hr-nav { display: flex; align-items: center; flex-wrap: wrap; gap: 12px; max-width: 1200px; margin: 16px auto; padding: 0 24px; }
.hr-nav a { padding: 8px 12px; color: #17324d; border-radius: 6px; text-decoration: none; }
.hr-nav a[aria-current='page'] { background: #176db3; color: #fff; }
.attendance-auth-error { max-width: 1152px; margin: 16px auto; }
@media (max-width: 520px) { .hr-nav { padding: 0 16px; } .attendance-auth-error { margin: 16px; } }

.login-form {
  display: flex;
  flex-direction: column;
  gap: 16px;
  margin-top: 16px;
}

.field {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.field label {
  font-weight: 600;
  color: #17324d;
}

.field input {
  width: 100%;
  box-sizing: border-box;
  padding: 10px 12px;
  border: 1px solid #8fa8be;
  border-radius: 6px;
  font: inherit;
}

.home-header {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  margin-bottom: 20px;
}

.role-box {
  margin-top: 16px;
  padding: 16px;
  background: #f5f9fc;
  border: 1px solid #d5e6f3;
  border-radius: 8px;
}
</style>
