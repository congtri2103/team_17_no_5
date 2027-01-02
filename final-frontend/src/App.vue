<script setup>
import { extendedApi, profileApi, routeAvailable } from './services/features.js'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import WorkspaceNav from './components/WorkspaceNav.vue'
import Overview from './views/Overview.vue'
import { Eye, EyeOff, Building2, UserRound, LockKeyhole, ArrowRight, ChevronLeft } from '@lucide/vue'
import RegisterView from './views/RegisterView.vue'
import ActivateView from './views/ActivateView.vue'
import ForgotPasswordView from './views/ForgotPasswordView.vue'
import SetPasswordView from './views/SetPasswordView.vue'
import AdminUsersView from './views/AdminUsersView.vue'
import ProfileView from './views/ProfileView.vue'
import MyRequests from './views/MyRequests.vue'
import { assetUrl } from './services/api.js'
import AppHeader from './components/AppHeader.vue'
import { toHeaderUser } from './components/headerMenu.js'
import { ApiError, apiRequest, setCsrfToken } from './services/api.js'
import { canAccessHash, defaultHashForRole, isKnownHash } from './services/roleShell.js'
import LeaveReview from './views/LeaveReview.vue'
import LeaveForm from './views/LeaveForm.vue'
import MyAttendance from './views/MyAttendance.vue'
import HrCalendar from './views/HrCalendar.vue'
import AttendanceView from './views/AttendanceView.vue'
import CompanyConfigView from './views/CompanyConfigView.vue'
import DepartmentView from './views/DepartmentView.vue'
import EmployeeView from './views/EmployeeView.vue'
import EmployeeFormView from './views/EmployeeFormView.vue'
import { editIdFromHash } from './views/employeeForm.js'

const route = ref(window.location.hash || '#/')
const syncRoute = () => {
  route.value = window.location.hash || '#/'
  reveal.value = false
  window.scrollTo(0,0)
}
window.addEventListener('hashchange', syncRoute)
onBeforeUnmount(() => window.removeEventListener('hashchange', syncRoute))

const checkingSession = ref(true)
const sessionNetworkError = ref('')
const busy = ref(false)
const currentUser = ref(null)

const companyCode = ref('')
const username = ref('')
const password = ref('')
const reveal = ref(false)
const errorMessage = ref('')
const fieldErrors = ref({})

const publicRoute = computed(() => route.value.split('?')[0])
const headerUser = computed(() => toHeaderUser({
  ...currentUser.value, avatar_url: assetUrl(currentUser.value?.avatar_url)
}))
function goLogin(prefill) {
  companyCode.value = prefill?.company_code || ''
  username.value = prefill?.email || ''
  errorMessage.value = ''
  navigate('#/')
}
const routeKnown = computed(() => isKnownHash(route.value))
const routeAllowed = computed(() => !currentUser.value || canAccessHash(currentUser.value.role, route.value))
const isHrAttendances = computed(() => currentUser.value?.role === 'hr' && route.value === '#/hr/attendances')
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
    } else if (err instanceof ApiError && err.status === 401 && route.value !== '#/' && route.value !== '' && !['#/activate','#/register','#/forgot-password','#/set-password'].includes(publicRoute.value)) {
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
  <div :class="currentUser ? 'workspace' : 'public'">
  <WorkspaceNav v-if="currentUser" :user="currentUser" :route="route" />
  <AppHeader v-if="currentUser" :user="headerUser" :profile-available="profileApi" @profile="navigate(defaultHashForRole(currentUser.role) + '/profile')"  @logout="handleLogout">
    <template #start>
      <div class="tenant"><Building2 :size="18"/><strong>{{ currentUser.company_name || 'Quản trị hệ thống' }}</strong></div>
    </template>
  </AppHeader>

  <aside v-if="!currentUser" class="landscape" aria-hidden="true">
    <div><span>HRM 17</span><p>Quản lý nhân sự<br>trong một không gian.</p></div>
  </aside>
  <main>
    <a v-if="!currentUser" class="brand" href="#/"><span class="mark"><i/><i/><i/></span>HRM <em>17</em></a>
    <p v-if="errorMessage && currentUser" class="error global-error" role="alert">{{ errorMessage }}</p>

    <section v-if="checkingSession" class="panel">
      <p role="status">Đang kiểm tra phiên đăng nhập…</p>
    </section>

    <section v-else-if="sessionNetworkError" class="panel" role="alert">
      <p class="error">{{ sessionNetworkError }}</p>
      <button type="button" @click="restoreSession">Thử lại</button>
    </section>

    <ActivateView v-else-if="publicRoute === '#/activate'" :key="route" @go-login="goLogin" />
    <SetPasswordView v-else-if="publicRoute === '#/set-password'" :key="route" @go-login="goLogin" />
    <RegisterView v-else-if="!currentUser && route === '#/register'" @go-login="goLogin" />
    <ForgotPasswordView v-else-if="!currentUser && route === '#/forgot-password'" @go-login="goLogin" />
    <section v-else-if="!currentUser" class="panel" aria-labelledby="login-title">
      <h1 id="login-title">Đăng nhập</h1>
      <p class="intro">Chào mừng bạn trở lại với HRM 17.</p>

      <p v-if="errorMessage" class="error" role="alert">{{ errorMessage }}</p>

      <form class="login-form" @submit.prevent="handleLogin" novalidate>
        <div class="field">
          <label for="company_code">Mã công ty <span>Chỉ dành cho nhân viên</span></label><Building2 :size="18"/>
          <input
            id="company_code"
            v-model="companyCode"
            type="text"
            autocomplete="organization"
            placeholder="Nhập mã công ty"
            :disabled="busy"
          />
        </div>

        <div class="field">
          <label for="username">Email hoặc tên đăng nhập</label><UserRound :size="18"/>
          <input
            id="username"
            v-model="username"
            type="text"
            autocomplete="username"
            placeholder="Nhập email hoặc tên đăng nhập"
            :disabled="busy"
          />
          <p v-if="fieldErrors.username" class="error">{{ fieldErrors.username }}</p>
        </div>

        <div class="field">
          <div class="password-line"><label for="password">Mật khẩu</label><a v-if="extendedApi" href="#/forgot-password">Quên mật khẩu HR?</a></div>
          <LockKeyhole :size="18"/>
          <input
            id="password"
            v-model="password"
            :type="reveal?'text':'password'" placeholder="Nhập mật khẩu"
            autocomplete="current-password"
            :disabled="busy"
          />
          <button class="reveal" type="button" :aria-label="reveal?'Ẩn mật khẩu':'Hiện mật khẩu'" @click="reveal=!reveal"><EyeOff v-if="reveal" :size="18"/><Eye v-else :size="18"/></button>
          <p v-if="fieldErrors.password" class="error">{{ fieldErrors.password }}</p>
        </div>

        <button type="submit" :disabled="busy">
          {{ busy ? 'Đang đăng nhập…' : 'Đăng nhập' }} <ArrowRight :size="18"/>
        </button>
      </form>
      <p v-if="extendedApi" class="signup">Chưa có tài khoản HR? <a href="#/register">Đăng ký công ty</a></p>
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

    <section v-else-if="!routeAvailable(route)" class="panel">
      <p>Chức năng này chưa có trên máy chủ hiện tại.</p>
      <a :href="defaultHashForRole(currentUser.role)">Về trang chủ</a>
    </section>

    <section v-else-if="route === '#/hr/attendance-list' || isHrAttendances || isHrDepartments || isHrEmployees || isHrConfig || isHrEmployeeNew || isHrEmployeeEdit" class="panel">
      <nav class="subview-bar" aria-label="Điều hướng HR">
        <button type="button" @click="navigate('#/hr')"><ChevronLeft :size="15"/> Tổng quan</button>
      </nav>
      <HrCalendar v-if="isHrAttendances" :company="currentUser.company_name" @auth-required="onAttendanceAuthRequired" />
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

    <AdminUsersView v-else-if="publicRoute === '#/admin/users'" :key="route" :initial-status="route.split('=')[1] || ''" @auth-required="onViewSessionLost" />
    <ProfileView v-else-if="route.endsWith('/profile')" :user="currentUser" @saved="currentUser = { ...currentUser, ...$event }" @session-lost="onViewSessionLost" />
    <MyRequests v-else-if="route === '#/employee/requests'" @session-lost="onViewSessionLost" />
    <LeaveReview v-else-if="route === '#/hr/leave'" @session-lost="onViewSessionLost" />
    <LeaveForm v-else-if="route === '#/employee/leave'" @session-lost="onViewSessionLost" />
    <MyAttendance v-else-if="route === '#/employee/attendance'" class="panel" @session-lost="onViewSessionLost" />
    <Overview v-else :user="currentUser" @session-lost="onViewSessionLost" />
  </main>
  </div>
</template>
