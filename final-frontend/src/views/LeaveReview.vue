<script setup>
import { ref, reactive, onMounted } from 'vue'
import { apiRequest } from '../services/api.js'
const emit = defineEmits(['session-lost'])
const api = '/app/controller/leave.php'
const filter = reactive({q:'',department:'',type:'',from:'',to:'',status:['1'],per_page:10})
const data = ref(null), busy = ref(false), error = ref(''), message = ref('')
const dialog = ref(null), current = ref(null), reason = ref('')
const period = r => r.start_date===r.end_date ? r.start_date+' · '+data.value.sessions[r.half_day] : r.start_date+' – '+r.end_date
async function load(page=1, decision=null) {
  if (busy.value) return
  error.value = message.value = ''
  busy.value = true
  try {
    if (decision) {
      const result = await apiRequest(api,{method:'POST', body:decision})
      dialog.value.close()
      message.value = (decision.action==='approve'?'Đã duyệt. ':'Đã từ chối. ')+(result.mail_sent?'Đã gửi email.':'Chưa gửi được email. Hãy thông báo trực tiếp cho nhân viên.')
    }
    const query = {...filter,status:filter.status.join(','),page}
    let rows = await apiRequest(api,{query})
    if (page>rows.pages) rows = await apiRequest(api,{query:{...query,page:rows.pages}})
    data.value = rows
  } catch (e) {
    if ([401,403].includes(e.status)) emit('session-lost')
    error.value = e.message
  } finally { busy.value = false }
}
function approve(r) {
  if (confirm('Duyệt đơn '+data.value.types[r.leave_type]+' của '+r.name+' ('+period(r)+', '+r.days+' ngày)?')) {
    load(data.value.page,{id:r.id,action:'approve'})
  }
}
function reject(r) {
  current.value = r
  reason.value = error.value = ''
  dialog.value.showModal()
}
onMounted(()=>load())
</script>
<template>
  <section class="panel">
    <a href="#/hr">← Trang chủ HR</a><h1>Duyệt nghỉ phép</h1>
    <form @submit.prevent="load()">
      <div class="filters">
        <label v-for="(name,id) in data?.statuses" :key="id"><input type="checkbox" :value="id" v-model="filter.status">{{ name }}</label>
      </div>
      <div class="filters">
        <label>Loại nghỉ<select v-model="filter.type"><option value="">Tất cả</option>
          <option v-for="(name,id) in data?.types" :key="id" :value="id">{{ name }}</option></select></label>
        <label>Phòng ban<select v-model="filter.department"><option value="">Tất cả</option>
          <option v-for="d in data?.departments" :key="d.id" :value="d.id">{{ d.name }}</option></select></label>
        <label>Mã hoặc tên<input v-model="filter.q" maxlength="100"></label>
        <label>Từ ngày<input type="date" v-model="filter.from"></label>
        <label>Đến ngày<input type="date" v-model="filter.to"></label>
        <label>Số dòng<select v-model="filter.per_page"><option>10</option><option>20</option></select></label>
        <button :disabled="busy">Tìm kiếm</button>
      </div>
    </form>
    <p role="alert" v-if="error">{{ error }}</p><p role="status">{{ message }}</p>
    <template v-if="data">
      <div class="scroll"><table>
        <thead><tr><th>Ngày gửi</th><th>Nhân viên</th><th>Loại nghỉ</th><th>Thời gian</th><th>Ngày</th><th>Lý do</th><th>Phép còn</th><th>Trạng thái</th><th>Xử lý</th></tr></thead>
        <tbody><tr v-for="r in data.rows" :key="r.id">
          <td>{{ r.created.slice(0,10) }}</td><td>{{ r.code }} – {{ r.name }}<br>{{ r.department }}</td>
          <td>{{ data.types[r.leave_type] }}</td><td>{{ period(r) }}</td><td>{{ r.days }}</td>
          <td :title="r.reason">{{ Array.from(r.reason).slice(0,50).join('') }}{{ r.reason.length>50?'…':'' }}</td>
          <td :class="{short:r.balance!==null && +r.balance < +r.days}">{{ r.balance ?? '—' }}</td>
          <td><b :class="'state'+r.status">{{ data.statuses[r.status] }}</b><br>{{ r.reject_reason }}</td>
          <td><template v-if="r.status==1"><button :disabled="busy" @click="approve(r)">Duyệt</button>
            <button :disabled="busy" @click="reject(r)">Từ chối</button></template></td>
        </tr></tbody>
      </table></div>
      <p v-if="!data.rows.length">Không có đơn phù hợp.</p>
      <button :disabled="busy||data.page===1" @click="load(data.page-1)">Trước</button>
      {{ data.page }} / {{ data.pages }}
      <button :disabled="busy||data.page>=data.pages" @click="load(data.page+1)">Sau</button>
    </template>
    <dialog ref="dialog">
      <form v-if="current" @submit.prevent="load(data.page,{action:'reject',id:current.id,reject_reason:reason})">
        <h2>Từ chối đơn của {{ current.name }}</h2>
        <label>Lý do từ chối<textarea required v-model="reason" maxlength="255" rows="4"></textarea></label>
        <p v-if="error" role="alert">{{ error }}</p>
        <button type="button" :disabled="busy" @click="dialog.close()">Đóng</button>
        <button :disabled="busy">Lưu</button>
      </form>
    </dialog>
  </section>
</template>
<style scoped>
.filters{display:flex;gap:12px;flex-wrap:wrap;align-items:end;margin:12px 0}
input,select,textarea{display:block;padding:8px;border:1px solid #a8b7c8;border-radius:6px}
input[type=checkbox]{display:inline;width:auto}
.scroll{overflow:auto;margin:16px 0}
table{border-collapse:collapse;width:100%}
td,th{padding:10px;text-align:left;border-bottom:1px solid #dee6ef;min-width:92px;overflow-wrap:anywhere}
th{background:#edf5fc}
button{margin:4px}
.short,.state3,[role=alert]{color:#a22620}
.state1{color:#885000}
.state2{color:#086342}
.state4{color:#64748b}
dialog{border:none;border-radius:14px;padding:24px}
dialog::backdrop{background:#13253a77}
textarea{width:100%}
</style>
