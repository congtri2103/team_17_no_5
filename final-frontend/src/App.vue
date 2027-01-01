<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import AppHeader from './components/AppHeader.vue'
import { toHeaderUser } from './components/headerMenu.js'
import { ApiError, apiRequest, setCsrfToken } from './services/api.js'
import { baseHash, canAccessHash, defaultHashForRole, isKnownHash } from './services/roleShell.js'
import AdminUsersView from './views/AdminUsersView.vue'
import ForgotPasswordView from './views/ForgotPasswordView.vue'
import SetPasswordView from './views/SetPasswordView.vue'
import LeaveReview from './views/LeaveReview.vue'
import LeaveForm from './views/LeaveForm.vue'
import MyAttendance from './views/MyAttendance.vue'
import HrCalendar from './views/HrCalendar.vue'
import AttendanceView from './views/AttendanceView.vue'
import CompanyConfigView from './views/CompanyConfigView.vue'
import RegisterView from './views/RegisterView.vue'
import ActivateView from './views/ActivateView.vue'
import DepartmentView from './views/DepartmentView.vue'
import EmployeeView from './views/EmployeeView.vue'
import EmployeeFormView from './views/EmployeeFormView.vue'
import { editIdFromHash } from './views/employeeForm.js'

const route = ref(window.location.hash || '#/')
const syncRoute = () => { route.value = window.location.hash || '#/' }
window.addEventListener('hashchange', syncRoute)
onBeforeUnmount(() => window.removeEventListener('hashchange', syncRoute))

const checkingSession = ref(true)
const sessionNetworkError = ref('')
const busy = ref(false)
const currentUser = ref(null)

const companyCode = ref('')
const username = ref('')
const password = ref('')
const errorMessage = ref('')
const fieldErrors = ref({})

const routeBase = computed(() => baseHash(route.value))
const headerUser = computed(() => toHeaderUser(currentUser.value))
const routeKnown = computed(() => isKnownHash(route.value))
const routeAllowed = computed(() => !currentUser.value || canAccessHash(currentUser.value.role, route.value))
const isHrAttendances = computed(() => currentUser.value?.role === 'hr' && routeBase.value === '#/hr/attendances')
const isAdminUsers = computed(() => currentUser.value?.role === 'admin' && route.value === '#/admin/users')
const isHrDepartments = computed(() => currentUser.value?.role === 'hr' && route.value === '#/hr/departments')
const isHrEmployees = computed(() => currentUser.value?.role === 'hr' && route.value === '#/hr/employees')
const isHrEmployeeNew = computed(() => currentUser.value?.role === 'hr' && route.value === '#/hr/employee-new')
const hrEmployeeEditId = computed(() => (currentUser.value?.role === 'hr' ? editIdFromHash(route.value) : ''))
const isHrEmployeeEdit = computed(() => hrEmployeeEditId.value !== '')
const isHrConfig = computed(() => currentUser.value?.role === 'hr' && route.value === '#/hr/company-config')

function navigate(hash) {
  window.location.hash = hash
  route.value = hash
}

function goLoginWithPrefill(prefill = null) {
  if (prefill?.company_code) companyCode.value = prefill.company_code
  if (prefill?.email) username.value = prefill.email
  navigate('#/')
}

function onAttendanceAuthRequired(status) {
  currentUser.value = null
  setCsrfToken(null)
  password.value = ''
  fieldErrors.value = {}
  errorMessage.value = status === 401
    ? 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'
    : 'Tài khoản không còn quyền xem bảng công. Vui lòng đăng nhập lại.'
  navigate('#/')
}

// Màn nghiệp vụ nhận 401/403 (hết phiên, HR bị khóa): quay về form đăng nhập kèm thông báo.
function onViewSessionLost() {
  currentUser.value = null
  setCsrfToken(null)
  password.value = ''
  fieldErrors.value = {}
  errorMessage.value = 'Phiên làm việc đã kết thúc hoặc tài khoản đã bị khóa. Vui lòng đăng nhập lại.'
  navigate('#/')
}

// Đổi tên công ty ở màn Cấu hình: cập nhật tên trên khung (header/trang chủ) mà không cần tải lại.
function onCompanyConfigSaved(name) {
  if (currentUser.value && name) currentUser.value = { ...currentUser.value, company_name: name }
}

async function restoreSession() {
  checkingSession.value = true
  sessionNetworkError.value = ''
  try {
    const data = await apiRequest('/app/controller/auth.php')
    currentUser.value = data
    setCsrfToken(data?.csrf_token ?? null)
    if (!route.value || route.value === '#' || route.value === '#/') {
      navigate(defaultHashForRole(data?.role))
    }
  } catch (err) {
    currentUser.value = null
    setCsrfToken(null)
    if (err instanceof ApiError && err.status === 0) {
      sessionNetworkError.value = err.message
    } else if (err instanceof ApiError && err.status === 401 && route.value !== '#/' && route.value !== '') {
      errorMessage.value = 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'
    }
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
    navigate(defaultHashForRole(data?.role))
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
    navigate('#/')
  } catch (err) {
    if (err instanceof ApiError && err.status === 401) {
      currentUser.value = null
      setCsrfToken(null)
      password.value = ''
      navigate('#/')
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
          navigate('#/')
          return
        }
      }
    }
    errorMessage.value = 'Đăng xuất chưa thành công, thử lại'
  } finally {
    busy.value = false
  }
}

onMounted(() => {
  restoreSession()
})
</script>

<template>
  <AppHeader :user="headerUser" @logout="handleLogout">
    <template #start>
      <strong>HRM · Nhóm 17</strong>
    </template>
  </AppHeader>

  <main>
    <p v-if="errorMessage && currentUser" class="error global-error" role="alert">{{ errorMessage }}</p>

    <section v-if="routeBase === '#/set-password'">
      <SetPasswordView @go-login="goLoginWithPrefill" />
    </section>

    <section v-else-if="checkingSession" class="panel">
      <p role="status">Đang kiểm tra phiên đăng nhập…</p>
    </section>

    <section v-else-if="sessionNetworkError" class="panel" role="alert">
      <p class="error">{{ sessionNetworkError }}</p>
      <button type="button" @click="restoreSession">Thử lại</button>
    </section>

    <section v-else-if="routeBase === '#/activate'">
      <ActivateView @go-login="navigate('#/')" />
    </section>

    <section v-else-if="!currentUser && routeBase === '#/register'">
      <RegisterView @go-login="navigate('#/')" />
    </section>

    <section v-else-if="!currentUser && route === '#/forgot-password'">
      <ForgotPasswordView @go-login="navigate('#/')" />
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
        <p class="register-link">
          Chưa có tài khoản công ty? <a href="#/register" @click.prevent="navigate('#/register')">Đăng ký công ty &amp; HR</a>
          · <a href="#/forgot-password" @click.prevent="navigate('#/forgot-password')">Quên mật khẩu? (Dành cho HR)</a>
        </p>
      </form>
    </section>

    <section v-else-if="!routeKnown" class="panel" role="alert">
      <h1>Không tìm thấy trang (404)</h1>
      <p class="error">Đường dẫn hiện tại không tồn tại.</p>
      <button type="button" @click="navigate(defaultHashForRole(currentUser.role))">
        Về trang chủ của tôi
      </button>
    </section>

    <section v-else-if="!routeAllowed" class="panel" role="alert">
      <h1>Không có quyền truy cập (403)</h1>
      <p class="error">Tài khoản hiện tại không có quyền mở đường dẫn này.</p>
      <button type="button" @click="navigate(defaultHashForRole(currentUser.role))">
        Về trang chủ của tôi
      </button>
    </section>

    <section v-else-if="isAdminUsers">
      <AdminUsersView @auth-required="onAttendanceAuthRequired" />
    </section>

    <section v-else-if="route === '#/hr/attendance-list' || isHrAttendances || isHrDepartments || isHrEmployees || isHrConfig || isHrEmployeeNew || isHrEmployeeEdit" class="panel">
      <nav class="subview-bar" aria-label="Điều hướng HR">
        <button type="button" @click="navigate('#/hr')">← Về trang chủ HR</button>
        <a href="#/hr/departments" :aria-current="isHrDepartments ? 'page' : undefined">Phòng ban</a>
        <a href="#/hr/employees" :aria-current="isHrEmployees ? 'page' : undefined">Nhân viên</a>
        <a href="#/hr/employee-new" :aria-current="isHrEmployeeNew ? 'page' : undefined">Thêm nhân viên</a>
        <a href="#/hr/company-config" :aria-current="isHrConfig ? 'page' : undefined">Cấu hình công ty</a>
        <a href="#/hr/attendances" :aria-current="isHrAttendances ? 'page' : undefined">Bảng công</a>
      </nav>
      <HrCalendar v-if="isHrAttendances" @auth-required="onAttendanceAuthRequired" />
      <AttendanceView v-else-if="route === '#/hr/attendance-list'" @auth-required="onAttendanceAuthRequired" />
      <DepartmentView v-else-if="isHrDepartments" @session-lost="onViewSessionLost" />
      <CompanyConfigView
        v-else-if="isHrConfig"
        @session-lost="onViewSessionLost"
        @saved="onCompanyConfigSaved"
        @go-home="navigate('#/hr')"
      />
      <EmployeeFormView
        v-else-if="isHrEmployeeNew"
        key="employee-new"
        @session-lost="onViewSessionLost"
        @go-list="navigate('#/hr/employees')"
        @go-home="navigate('#/hr')"
      />
      <EmployeeFormView
        v-else-if="isHrEmployeeEdit"
        :key="'employee-edit-' + hrEmployeeEditId"
        :employee-id="hrEmployeeEditId"
        @session-lost="onViewSessionLost"
        @go-list="navigate('#/hr/employees')"
        @go-home="navigate('#/hr')"
      />
      <EmployeeView v-else @session-lost="onViewSessionLost" />
    </section>

    <LeaveReview v-else-if="route === '#/hr/leave'" @session-lost="onViewSessionLost" />
    <LeaveForm v-else-if="route === '#/employee/leave'" @session-lost="onViewSessionLost" />
    <MyAttendance v-else-if="route === '#/employee/attendance'" class="panel" @session-lost="onViewSessionLost" />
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
      </div>

      <div v-if="currentUser.role === 'admin'" class="role-box">
        <h2>Khu vực Quản trị hệ thống</h2>
        <p>Tài khoản: <code>{{ currentUser.login_id }}</code></p>
        <div class="hr-actions">
          <a class="nav-link" href="#/admin/users">Quản lý tài khoản công ty</a>
        </div>
      </div>

      <div v-else-if="currentUser.role === 'hr'" class="role-box">
        <h2>Khu vực Quản trị nhân sự (HR)</h2>
        <p>Email: <code>{{ currentUser.email }}</code></p>
        <div class="hr-actions">
          <a class="nav-link" href="#/hr/leave">Duyệt nghỉ phép</a>
          <a class="nav-link" href="#/hr/departments">Phòng ban</a>
          <a class="nav-link" href="#/hr/employees">Nhân viên</a>
          <a class="nav-link" href="#/hr/employee-new">Thêm nhân viên</a>
          <a class="nav-link" href="#/hr/company-config">Cấu hình công ty</a>
          <a class="nav-link" href="#/hr/attendances">Bảng công tháng</a>
          <a class="nav-link" href="#/hr/attendance-list">Danh sách công</a>
        </div>
      </div>

      <div v-else class="role-box">
        <h2>Khu vực Nhân viên</h2>
        <p>Mã NV: <code>{{ currentUser.code }}</code> · Email: <code>{{ currentUser.email }}</code></p>
        <a class="nav-link" href="#/employee/leave">Đăng ký nghỉ phép</a>
        <MyAttendance compact @session-lost="onViewSessionLost" />
      </div>
    </section>
  </main>
</template>

<style scoped>
.global-error {
  margin-bottom: 16px;
}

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

.hr-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  margin-top: 12px;
}

.nav-link {
  display: inline-block;
  padding: 8px 14px;
  background: #17324d;
  color: #fff;
  text-decoration: none;
  border-radius: 6px;
  font-weight: 600;
}

.subview-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
  margin-bottom: 16px;
}

.subview-bar a {
  padding: 8px 12px;
  color: #17324d;
  border-radius: 6px;
  text-decoration: none;
}

.subview-bar a[aria-current='page'] {
  background: #176db3;
  color: #fff;
}
</style>
