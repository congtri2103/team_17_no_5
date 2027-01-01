<script setup>
import { ref, onMounted } from 'vue'
import { apiRequest, assetUrl } from '../services/api.js'
import { PHONE_PATTERN, applySaved, feedbackMessage } from './profileForm.js'

const { user } = defineProps({ user: { type: Object, required: true } })
const emit = defineEmits(['session-lost', 'saved'])
const endpoint = '/app/controller/profile.php'
const employee = user.role === 'employee'
const labels = { department:'Phòng ban', job_title:'Chức danh', level:'Cấp bậc', skills:'Kỹ năng', contract_type:'Hợp đồng', join_date:'Ngày vào làm' }
const info = ref(null), busy = ref(false), feedback = ref({})
async function submit(kind, form) {
  busy.value = true
  feedback.value = { kind }
  try {
    if (!form) info.value = await apiRequest(endpoint)
    else {
      const data = new FormData(form)
      const password = kind === 'password'
      const result = await apiRequest(endpoint, { method:'POST', body:password ? Object.fromEntries(data) : data })
      if (password) form.reset()
      else {
        form.elements.avatar.value = ''
        info.value = applySaved(info.value, result)
        emit('saved', result)
      }
      feedback.value.message = password ? 'Đã đổi mật khẩu.' : 'Đã cập nhật hồ sơ.'
    }
  } catch (e) {
    if ([401,403].includes(e.status)) emit('session-lost')
    feedback.value.error = feedbackMessage(e)
  } finally { busy.value = false }
}
onMounted(() => submit('load'))
</script>
<template>
  <section class="panel">
    <a :href="'#/'+user.role">← Trang chủ</a>
    <h1>Hồ sơ của tôi</h1>
    <p v-if="feedback.kind==='load' && feedback.error" class="error">{{ feedback.error }}</p>
    <template v-if="info">
      <img v-if="user.avatar_url" :src="assetUrl(user.avatar_url)" alt="Ảnh đại diện" width="88" height="88">
      <h2>{{ user.name }}</h2>
      <p>{{ user.email }} · {{ user.company_name }} ({{ user.company_code }})</p>
      <dl v-if="employee">
        <dt>Mã nhân viên</dt><dd>{{ user.code }}</dd>
        <template v-for="(label,key) in labels" :key="key"><dt>{{ label }}</dt><dd>{{ info[key] || '—' }}</dd></template>
      </dl>
      <form @submit.prevent="submit('profile',$event.currentTarget)">
        <label v-if="employee">Số điện thoại<input :key="info.phone" name="phone" type="tel" :value="info.phone" maxlength="11" :pattern="PHONE_PATTERN" title="Để trống hoặc 10–11 chữ số, bắt đầu bằng 0"></label>
        <label v-else>Tên hiển thị<input name="name" :value="user.name" required maxlength="50"></label>
        <label>Ảnh đại diện (tối đa 2 MB)<input type="file" name="avatar" :accept="employee ? 'image/jpeg,image/png' : 'image/jpeg,image/png,image/gif'"></label>
        <button :disabled="busy">Cập nhật hồ sơ</button>
        <p v-if="feedback.kind==='profile'" role="status" :class="feedback.error?'error':'success'">{{ feedback.error || feedback.message }}</p>
      </form>
      <form @submit.prevent="submit('password',$event.currentTarget)">
        <h2>Đổi mật khẩu</h2>
        <label>Mật khẩu hiện tại<input type="password" name="current" autocomplete="current-password" required></label>
        <label>Mật khẩu mới (8–32 ký tự, có chữ và số)<input type="password" name="password" autocomplete="new-password" required minlength="8" maxlength="32"></label>
        <label>Nhập lại mật khẩu mới<input type="password" name="confirm" autocomplete="new-password" required></label>
        <button :disabled="busy">Đổi mật khẩu</button>
        <p v-if="feedback.kind==='password'" role="status" :class="feedback.error?'error':'success'">{{ feedback.error || feedback.message }}</p>
      </form>
    </template>
  </section>
</template>
<style scoped>
form,label{display:grid;gap:10px}
form{border-top:1px solid #d5e6f3;padding-top:24px;margin-top:24px;max-width:520px}
input{font:inherit;min-width:0;padding:10px;border:1px solid #8fa8be;border-radius:6px}
dl{display:grid;grid-template-columns:1fr 2fr;gap:10px}
dd{margin:0;font-weight:600}
img{border-radius:50%;object-fit:cover}
</style>
