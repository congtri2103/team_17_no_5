<script setup>
import { onMounted, ref } from 'vue'
import { apiRequest } from '../services/api.js'

const emit = defineEmits(['go-login'])

const loading = ref(true)
const successMessage = ref('')
const errorMessage = ref('')

function readToken() {
  const hash = window.location.hash || ''
  const qIndex = hash.indexOf('?')
  if (qIndex !== -1) {
    const params = new URLSearchParams(hash.slice(qIndex + 1))
    const t = params.get('token')
    if (t) return t
  }
  return new URLSearchParams(window.location.search).get('token') || ''
}

onMounted(async () => {
  const token = readToken()
  if (!token) {
    loading.value = false
    errorMessage.value = 'Thiếu mã kích hoạt trong đường dẫn.'
    return
  }
  try {
    await apiRequest('/app/controller/activate.php', { query: { token } })
    successMessage.value = 'Kích hoạt tài khoản thành công. Bạn có thể đăng nhập ngay bây giờ.'
  } catch (err) {
    errorMessage.value = err?.message || 'Kích hoạt tài khoản thất bại.'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <section class="panel" aria-labelledby="activate-title">
    <h1 id="activate-title">Kích hoạt tài khoản HR</h1>
    <p v-if="loading" role="status">Đang xác thực liên kết kích hoạt…</p>
    <div v-else-if="successMessage">
      <p class="success" role="status">{{ successMessage }}</p>
      <button type="button" @click="emit('go-login')">Đến trang đăng nhập</button>
    </div>
    <div v-else>
      <p class="error" role="alert">{{ errorMessage }}</p>
      <button type="button" @click="emit('go-login')">Về trang đăng nhập</button> <a href="#/register">Đăng ký lại</a>
    </div>
  </section>
</template>
