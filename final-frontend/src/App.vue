<script setup>
import { onBeforeUnmount, ref } from 'vue'
import { ApiError, apiRequest } from './services/api.js'
import DepartmentView from './views/DepartmentView.vue'

// Điểm mở màn Phòng ban (#16); A gắn vào khung trang chủ HR ở #15 sau khi có đăng nhập.
const route = ref(window.location.hash)
const syncRoute = () => { route.value = window.location.hash }
window.addEventListener('hashchange', syncRoute)
onBeforeUnmount(() => window.removeEventListener('hashchange', syncRoute))

const busy = ref(false)
const connected = ref(false)
const error = ref('')
const items = ref([])
async function checkConnection() {
  busy.value = true
  connected.value = false
  error.value = ''
  items.value = []
  try {
    const data = await apiRequest('/app/controller/announcement.php', { query: { page: 1, per_page: 5 } })
    if (!Array.isArray(data?.items)) throw new ApiError('API mẫu chưa trả danh sách theo cấu trúc của thầy.', 200)
    items.value = data.items
    connected.value = true
  } catch (e) {
    error.value = e.message
  } finally { busy.value = false }
}
</script>

<template>
  <main v-if="route === '#/departments'">
    <p class="eyebrow">NHÓM 17 · ĐỀ NO5 HRM</p>
    <DepartmentView />
  </main>
  <main v-else>
    <p class="eyebrow">NHÓM 17 · ĐỀ NO5 HRM</p>
    <h1>Kiểm tra bộ khung dự án</h1>
    <p class="intro">Dùng API mẫu của giảng viên để xác nhận Vue, PHP và MySQL đã kết nối.</p>
    <section class="panel" aria-labelledby="connection-title">
      <h2 id="connection-title">Kết nối môi trường</h2>
      <p>Mỗi thành viên chạy kiểm tra này trên máy mình sau khi làm theo README.</p>
      <button type="button" :disabled="busy" @click="checkConnection">{{ busy ? 'Đang kiểm tra…' : 'Kiểm tra PHP và database' }}</button>
      <p v-if="busy" role="status">Đang đọc dữ liệu từ máy chủ…</p>
      <p v-else-if="error" class="error" role="alert">{{ error }}</p>
      <template v-else-if="connected">
        <p class="success" role="status">Kết nối thành công: Vue → PHP → MySQL.</p>
        <ul v-if="items.length">
          <li v-for="item in items" :key="item.id"><strong>{{ item.title }}</strong><p>{{ item.content }}</p></li>
        </ul>
        <p v-else>API hoạt động, bảng thông báo hiện chưa có dữ liệu.</p>
      </template>
    </section>
    <p class="note">Bản chuẩn bị môi trường cho T2. Các màn hình nghiệp vụ sẽ được A/B/C bổ sung theo phân công.</p>
  </main>
</template>
