<script setup>
import { ref, reactive, onMounted, nextTick } from 'vue'
import { apiRequest } from '../services/api.js'
const emit = defineEmits(['auth-required'])
const api = '/app/controller/hr_calendar.php'
const grid = ref(null), modal = ref(null), selected = ref(null), error = ref(''), busy = ref(false)
const filter = reactive({month:'',department:'',q:''})
const form = reactive({})
const hours = a => a ? a.check_in.slice(11)+' – '+(a.check_out?.slice(11)||'…') : 'Chưa có công'
async function load(page=1, save=false) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    if (save) {
      await apiRequest(api,{method:'POST',body:form})
      modal.value.close()
    }
    grid.value = await apiRequest(api,{query:{...filter,month:filter.month||undefined,page}})
    filter.month = grid.value.month
  } catch(e) {
    error.value = e.message
    if ([401,403].includes(e.status)) emit('auth-required',e.status)
  } finally { busy.value = false }
}
async function edit(row,day) {
  error.value = ''
  selected.value = {name:row.name,...day}
  Object.assign(form,{employee_id:row.id,date:day.date,check_in:day.attendance?.check_in.slice(11)||'',
    check_out:day.attendance?.check_out?.slice(11)||'',reason:''})
  await nextTick()
  modal.value.showModal()
}
onMounted(()=>load())
</script>
<template>
  <h2>Bảng công tháng</h2>
  <form class="filters" @submit.prevent="load()">
    <label>Tháng<input type="month" required v-model="filter.month" :max="grid?.today.slice(0,7)"></label>
    <label>Phòng ban<select v-model="filter.department"><option value="">Tất cả</option>
      <option v-for="d in grid?.departments" :key="d.id" :value="d.id">{{ d.name }}</option></select></label>
    <label>Mã hoặc tên<input v-model="filter.q" maxlength="100"></label><button :disabled="busy">Xem</button>
  </form>
  <p role="alert" v-if="error">{{ error }}</p>
  <template v-if="grid">
    <p>✓ Đủ công · M Muộn · S Sớm · • Đang làm · T Thiếu giờ ra · P Phép · ½P Nửa ngày · KL Không lương · V Vắng</p>
    <div class="scroll" v-if="grid.rows.length"><table>
      <thead><tr><th>Nhân viên</th>
        <th v-for="(d,i) in grid.rows[0].days" :key="d.date" :class="{off:!d.working}">{{ i+1 }}<br>{{ d.weekday==='7'?'CN':'T'+(+d.weekday+1) }}</th>
        <th v-for="label in ['Công','Muộn','Sớm','Phép','KL','Vắng']" :key="label">{{ label }}</th>
      </tr></thead>
      <tbody><tr v-for="r in grid.rows" :key="r.id">
        <th>{{ r.code }}<br>{{ r.name }}</th>
        <td v-for="d in r.days" :key="d.date" :class="{off:!d.working}">
          <button :disabled="busy||!d.active||d.date>grid.today" :title="hours(d.attendance)+' '+d.note"
            :aria-label="r.name+' '+d.date+' '+d.symbol" @click="edit(r,d)">{{ d.symbol }}</button>
        </td>
        <td v-for="key in ['worked','late','early','paid','unpaid','absent']" :key="key">{{ r.total[key] }}</td>
      </tr></tbody>
    </table></div>
    <p v-else>Không có nhân viên phù hợp.</p>
    <button :disabled="busy||grid.page<=1" @click="load(grid.page-1)">Trước</button>
    {{ grid.page }} / {{ grid.pages }}
    <button :disabled="busy||grid.page>=grid.pages" @click="load(grid.page+1)">Sau</button>
  </template>
  <dialog ref="modal" @close="selected=null; error=''">
    <form v-if="selected" @submit.prevent="load(grid.page,true)">
      <h3>{{ selected.name }} · {{ form.date }}</h3>
      <p>{{ hours(selected.attendance) }} · {{ selected.note }}</p>
      <p v-if="selected.attendance">IP {{ selected.attendance.check_in_ip }} / {{ selected.attendance.check_out_ip }}
        · Muộn {{ selected.attendance.late_minutes }} phút · Sớm {{ selected.attendance.early_minutes }} phút</p>
      <p v-if="selected.attendance?.edited_by">HR #{{ selected.attendance.edited_by }} · {{ selected.attendance.updated }}</p>
      <label>Giờ vào<input required type="time" step="1" v-model="form.check_in"></label>
      <label>Giờ ra<input type="time" step="1" v-model="form.check_out"></label>
      <label>Lý do sửa<textarea required maxlength="255" v-model="form.reason"></textarea></label>
      <p role="alert" v-if="error">{{ error }}</p>
      <button type="button" :disabled="busy" @click="modal.close()">Đóng</button>
      <button :disabled="busy">Lưu công</button>
    </form>
  </dialog>
</template>
<style scoped>
.filters{display:flex;gap:12px;align-items:end;flex-wrap:wrap}
label{display:grid;gap:5px;margin:8px 0}
input,select,textarea{padding:9px;border:1px solid #aabbca;border-radius:6px}
.scroll{overflow:auto;margin-bottom:16px;max-height:65vh}
table{border-spacing:0;white-space:nowrap}
th,td{text-align:center;padding:4px;border:1px solid #e2e8f0;background:white}
th:first-child{position:sticky;left:0;text-align:left;padding:8px;z-index:1}
thead th{position:sticky;top:0;z-index:2;background:#eaf3ff}
thead th:first-child{z-index:3}
.off{background:#edf0f3}
td button{background:transparent;color:#13477b;min-width:36px;min-height:36px;padding:4px;border:none}
td button:hover{background:#cfe9ff}
dialog{width:min(480px,92vw);border:none;border-radius:14px;padding:24px}
dialog::backdrop{background:#13253a77}
[role=alert]{color:#a22620}
</style>
