<script setup>
// Header dùng chung (Issue #8). Chỉ hiển thị: nhận user qua props, phát sự kiện logout/profile.
// Không gọi API và không có dữ liệu người dùng viết cứng; A nối đăng xuất, T5 nối hồ sơ.
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue'
import { displayName, menuHeading, menuItems, safeAvatarUrl } from './headerMenu.js'

const props = defineProps({
  // { role: 'admin'|'hr'|'employee', name, email?, companyName?, employeeCode?, avatarUrl?, loginAt? }
  // null/undefined (đang tải, chưa đăng nhập): không hiển thị khối tài khoản.
  user: { type: Object, default: null },
  // Mục hồ sơ chỉ hiện khi true (màn hồ sơ thuộc mốc T5).
  profileAvailable: { type: Boolean, default: false },
})
const emit = defineEmits(['logout', 'profile'])

const menuId = useId()
const open = ref(false)
const avatarFailed = ref(false)
const root = ref(null)
const trigger = ref(null)
const menu = ref(null)

const name = computed(() => displayName(props.user))
const heading = computed(() => menuHeading(props.user))
const items = computed(() => menuItems(props.user?.role, { profileAvailable: props.profileAvailable }))
const avatarSrc = computed(() => (avatarFailed.value ? null : safeAvatarUrl(props.user?.avatarUrl)))

watch(() => props.user?.avatarUrl, () => { avatarFailed.value = false })
watch(() => props.user, (user) => { if (!user) open.value = false })

function close(returnFocus = false) {
  if (!open.value) return
  open.value = false
  if (returnFocus) trigger.value?.focus()
}

function menuButtons() {
  return menu.value ? [...menu.value.querySelectorAll('[role="menuitem"]')] : []
}

async function openMenu(focusFirst = false) {
  open.value = true
  if (focusFirst) {
    await nextTick()
    menuButtons()[0]?.focus()
  }
}

function toggle() {
  if (open.value) close()
  else openMenu()
}

function focusAt(index) {
  const buttons = menuButtons()
  if (buttons.length) buttons[(index + buttons.length) % buttons.length].focus()
}

function move(step) {
  const current = menuButtons().indexOf(document.activeElement)
  focusAt(current === -1 ? (step > 0 ? 0 : -1) : current + step)
}

function select(item) {
  close()
  emit(item.key)
}

// Bấm ra ngoài khối tài khoản thì đóng menu.
function onPointerDown(event) {
  if (open.value && root.value && !root.value.contains(event.target)) close()
}

// Tab rời khỏi khối tài khoản cũng đóng menu.
function onFocusOut(event) {
  if (open.value && root.value && event.relatedTarget && !root.value.contains(event.relatedTarget)) close()
}

onMounted(() => document.addEventListener('pointerdown', onPointerDown, true))
onBeforeUnmount(() => document.removeEventListener('pointerdown', onPointerDown, true))
</script>

<template>
  <header class="app-header">
    <div class="start"><slot name="start" /></div>
    <div v-if="user" ref="root" class="account" @keydown.esc.stop="close(true)" @focusout="onFocusOut">
      <button
        ref="trigger"
        type="button"
        class="account-btn"
        aria-haspopup="menu"
        :aria-expanded="open ? 'true' : 'false'"
        :aria-controls="open ? menuId : undefined"
        @click="toggle"
        @keydown.down.prevent="openMenu(true)"
      >
        <span class="avatar" aria-hidden="true">
          <img v-if="avatarSrc" :src="avatarSrc" alt="" width="32" height="32" referrerpolicy="no-referrer" @error="avatarFailed = true" />
          <svg v-else viewBox="0 0 40 40" focusable="false">
            <rect width="40" height="40" fill="#C9CED6" />
            <circle cx="20" cy="15.5" r="7.5" fill="#fff" fill-opacity=".85" />
            <path d="M5 40c1.2-9 7.6-13.5 15-13.5S33.8 31 35 40z" fill="#fff" fill-opacity=".85" />
          </svg>
        </span>
        <span class="name">{{ name }}</span>
        <span class="caret" aria-hidden="true">▾</span>
      </button>
      <div
        v-if="open"
        :id="menuId"
        ref="menu"
        class="menu"
        role="menu"
        @keydown.down.prevent="move(1)"
        @keydown.up.prevent="move(-1)"
        @keydown.home.prevent="focusAt(0)"
        @keydown.end.prevent="focusAt(-1)"
      >
        <p v-if="heading" class="heading">{{ heading }}</p>
        <button v-for="item in items" :key="item.key" type="button" role="menuitem" class="menu-item" @click="select(item)">
          {{ item.label }}
        </button>
      </div>
    </div>
  </header>
</template>

<style scoped>
.app-header { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 10px 24px; background: #fff; border-bottom: 1px solid #bfe0f7; color: #17324d; }
.start { min-width: 0; }
.account { position: relative; margin-left: auto; }
.account-btn { display: flex; width: auto; align-items: center; gap: 8px; padding: 4px 8px; font-weight: 600; color: #17324d; background: transparent; border: 1px solid transparent; border-radius: 999px; }
.account-btn:hover, .account-btn[aria-expanded='true'] { background: #eaf4fc; }
.avatar { display: block; flex: none; width: 32px; height: 32px; border-radius: 50%; overflow: hidden; background: #c9ced6; }
.avatar img, .avatar svg { display: block; width: 100%; height: 100%; object-fit: cover; }
.name { max-width: 180px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.caret { font-size: 11px; color: #526e84; }
.menu { position: absolute; top: calc(100% + 6px); right: 0; z-index: 20; min-width: 220px; max-width: 280px; padding: 6px 0; background: #fff; border: 1px solid #bfe0f7; border-radius: 10px; box-shadow: 0 8px 24px rgba(23, 50, 77, .14); }
.heading { margin: 0; padding: 8px 14px 10px; font-size: 12px; line-height: 1.5; color: #526e84; border-bottom: 1px solid #e3f0fa; overflow-wrap: anywhere; }
.menu-item { display: block; width: 100%; padding: 9px 14px; text-align: left; font-weight: 500; color: #17324d; background: transparent; border-radius: 0; }
.menu-item:hover, .menu-item:focus-visible { background: #eaf4fc; }
@media (max-width: 520px) { .app-header { padding: 8px 12px; } .name { max-width: 100px; } .menu { min-width: 200px; } }
</style>
