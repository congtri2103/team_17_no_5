<script setup>
import { onMounted, ref } from 'vue'
import { apiRequest } from '../services/api.js'

const props = defineProps({
  user: { type: Object, required: true },
})
const emit = defineEmits(['session-lost', 'saved'])

const endpoint = '/app/controller/profile.php'
const info = ref(null)
const name = ref(props.user.name || '')
const avatarPreview = ref(props.user.avatar_url || '')
const busy = ref(false)
const profileMessage = ref('')
const profileError = ref('')
const passwordMessage = ref('')
const passwordError = ref('')
const showPasswords = ref(false)

const currentPw = ref('')
const newPw = ref('')
const confirmPw = ref('')

async function loadProfile() {
  busy.value = true
  profileError.value = ''
  try {
    const data = await apiRequest(endpoint)
    info.value = data
    name.value = data?.name || props.user.name || ''
    avatarPreview.value = data?.avatar_url || ''
  } catch (err) {
    if (err.status === 401 || err.status === 403) {
      emit('session-lost')
      return
    }
    profileError.value = err.message || 'Không tải được thông tin hồ sơ.'
  } finally {
    busy.value = false
  }
}

function onFileChange(event) {
  const file = event.target.files?.[0]
  if (!file) {
    return
  }
  avatarPreview.value = URL.createObjectURL(file)
}

async function submitProfile(event) {
  busy.value = true
  profileMessage.value = ''
  profileError.value = ''
  try {
    const formData = new FormData(event.target)
    const result = await apiRequest(endpoint, {
      method: 'POST',
      body: formData,
    })
    if (event.target.elements.avatar) {
      event.target.elements.avatar.value = ''
    }
    if (result?.avatar_url) {
      avatarPreview.value = result.avatar_url
    }
    profileMessage.value = 'Đã cập nhật hồ sơ.'
    emit('saved', result)
  } catch (err) {
    if (err.status === 401 || err.status === 403) {
      emit('session-lost')
      return
    }
    profileError.value = err.message || 'Cập nhật hồ sơ thất bại.'
  } finally {
    busy.value = false
  }
}

async function submitPassword() {
  busy.value = true
  passwordMessage.value = ''
  passwordError.value = ''
  try {
    await apiRequest(endpoint, {
      method: 'POST',
      body: {
        current: currentPw.value,
        password: newPw.value,
        confirm: confirmPw.value,
      },
    })
    currentPw.value = ''
    newPw.value = ''
    confirmPw.value = ''
    passwordMessage.value = 'Đã đổi mật khẩu.'
  } catch (err) {
    if (err.status === 401 || err.status === 403) {
      emit('session-lost')
      return
    }
    passwordError.value = err.message || 'Đổi mật khẩu thất bại.'
  } finally {
    busy.value = false
  }
}

onMounted(loadProfile)
</script>

<template>
  <section class="panel">
    <a :href="'#/' + user.role">← Trang chủ</a>
    <h1>Hồ sơ của tôi</h1>

    <div class="profile-grid">
      <form class="profile-card" @submit.prevent="submitProfile">
        <h2>Thông tin cá nhân</h2>
        <div v-if="avatarPreview" class="avatar-preview">
          <img :src="avatarPreview" alt="Ảnh đại diện" width="88" height="88" />
        </div>
        <div class="field">
          <label for="profile-email">Email</label>
          <input id="profile-email" type="email" :value="info?.email || user.email || ''" disabled />
        </div>
        <div class="field">
          <label for="profile-name">Tên hiển thị</label>
          <input id="profile-name" name="name" v-model="name" type="text" maxlength="50" required :disabled="busy" />
        </div>
        <div class="field">
          <label for="profile-avatar">Ảnh đại diện (jpg, jpeg, png, gif · tối đa 2MB)</label>
          <input id="profile-avatar" name="avatar" type="file" accept=".jpg,.jpeg,.png,.gif" :disabled="busy" @change="onFileChange" />
        </div>
        <p v-if="profileError" class="error">{{ profileError }}</p>
        <p v-if="profileMessage" class="success">{{ profileMessage }}</p>
        <button type="submit" :disabled="busy">Lưu thông tin</button>
      </form>

      <form class="profile-card" @submit.prevent="submitPassword">
        <h2>Đổi mật khẩu</h2>
        <div class="field">
          <label for="pw-current">Mật khẩu hiện tại</label>
          <input id="pw-current" v-model="currentPw" :type="showPasswords ? 'text' : 'password'" required :disabled="busy" />
        </div>
        <div class="field">
          <label for="pw-new">Mật khẩu mới (8–32 ký tự, có chữ và số)</label>
          <input id="pw-new" v-model="newPw" :type="showPasswords ? 'text' : 'password'" minlength="8" maxlength="32" required :disabled="busy" />
        </div>
        <div class="field">
          <label for="pw-confirm">Nhập lại mật khẩu mới</label>
          <input id="pw-confirm" v-model="confirmPw" :type="showPasswords ? 'text' : 'password'" minlength="8" maxlength="32" required :disabled="busy" />
        </div>
        <label class="toggle-pw">
          <input v-model="showPasswords" type="checkbox" />
          Hiện mật khẩu
        </label>
        <p v-if="passwordError" class="error">{{ passwordError }}</p>
        <p v-if="passwordMessage" class="success">{{ passwordMessage }}</p>
        <button type="submit" :disabled="busy">Đổi mật khẩu</button>
      </form>
    </div>
  </section>
</template>
