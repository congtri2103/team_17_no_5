<script setup>
import { extendedApi } from '../services/features.js'
import { ref, reactive, computed, onMounted } from 'vue'
import { apiRequest } from '../services/api.js'
const emit = defineEmits(['session-lost'])
const endpoint = '/app/controller/leave.php'
const form = reactive({leave_type:1,half_day:0,start_date:'',end_date:'',reason:''})
const info = ref(null), preview = ref(null), done = ref(null), error = ref(''), busy = ref(false)
const days = computed(() => {
  if (form.start_date.length!==10 || form.end_date.length!==10 || !info.value || !form.start_date || !form.end_date || form.start_date.slice(0,4)!==form.end_date.slice(0,4)) return 0
  let count = 0
  for (let t=Date.parse(form.start_date); t<=Date.parse(form.end_date); t+=86400000) {
    if (info.value.work_days.includes(new Date(t).getUTCDay() || 7)) count++
  }
  return form.half_day ? (form.start_date===form.end_date && count ? 0.5 : 0) : count
})
async function request(action) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    if (!action) info.value = await apiRequest(endpoint,{query:{year:form.start_date.slice(0,4)||undefined}})
    else {
      const result = await apiRequest(endpoint,{method:'POST',body:{...form,action}})
      if (action==='confirm') preview.value = result
      else done.value = result
    }
  } catch (e) {
    if ([401,403].includes(e.status)) emit('session-lost')
    error.value = e.message
    preview.value = null
  } finally { busy.value = false }
}
onMounted(()=>request())
</script>
<template>
  <section class="panel">
    <a href="#/employee">← Trang chủ</a><template v-if="extendedApi"> · <a href="#/employee/requests">Đơn của tôi</a></template><h1>Đăng ký nghỉ phép</h1>
    <p v-if="error" role="alert">{{ error }}</p>
    <template v-if="done">
      <h2>Bạn đã đăng ký thành công đơn nghỉ.</h2>
      <p>{{ done.mail_sent ? 'Đã gửi email cho HR.' : 'Đã lưu đơn nhưng chưa gửi được email. Hãy báo HR, không tạo lại đơn.' }}</p>
    </template>
    <template v-else-if="info">
      <p>Phép năm {{ (form.start_date||info.today).slice(0,4) }} còn lại · <b>{{ info.balance }} ngày</b></p>
      <fieldset :disabled="busy">
        <template v-if="preview">
          <h2>Xác nhận đơn</h2>
          <p>{{ info.types[preview.leave_type] }} · {{ info.sessions[preview.half_day] }}</p>
          <p>{{ preview.start_date }} – {{ preview.end_date }} · {{ preview.days }} ngày</p>
          <p>{{ preview.reason }}</p>
          <button @click="preview=null">Sửa lại</button>
          <button @click="request('create')">Gửi đơn</button>
        </template>
        <form v-else @submit.prevent="request('confirm')">
          <label>Loại nghỉ<select v-model.number="form.leave_type"><option v-for="(name,id) in info.types" :key="id" :value="+id">{{ name }}</option></select></label>
          <label>Từ ngày<input type="date" required v-model="form.start_date" @change="request()"></label>
          <label>Đến ngày<input type="date" required v-model="form.end_date"></label>
          <div><label v-for="(name,id) in info.sessions" :key="id"><input type="radio" v-model="form.half_day" :value="+id">{{ name }}</label></div>
          <strong>{{ days }} ngày nghỉ</strong>
          <label>Lý do<textarea required rows="4" maxlength="500" v-model="form.reason"></textarea></label>
          <button>Xác nhận</button>
        </form>
      </fieldset>
    </template>
  </section>
</template>
<style scoped>
fieldset{border:0;padding:0;min-width:0}
form,form>label{display:grid;gap:12px}
form{max-width:560px}
input,textarea,select{padding:10px;border:1px solid #9cabbc;border-radius:6px;font:inherit}
input[type=radio]{width:auto}
button,label{margin-right:12px}
[role=alert]{color:#a22620}
p{overflow-wrap:anywhere}
</style>
