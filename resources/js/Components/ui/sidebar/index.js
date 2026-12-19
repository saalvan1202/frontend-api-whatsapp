import { useMediaQuery } from "@vueuse/core";
import { createContext } from "reka-ui";
import { computed, ref, watchEffect } from "vue";

export const SIDEBAR_COOKIE_NAME = "sidebar_state";
export const SIDEBAR_COOKIE_MAX_AGE = 60 * 60 * 24 * 7;
export const SIDEBAR_WIDTH = "16rem";
export const SIDEBAR_WIDTH_MOBILE = "18rem";
export const SIDEBAR_WIDTH_ICON = "3rem";
export const SIDEBAR_KEYBOARD_SHORTCUT = "b";

export const [useSidebar, provideSidebar] = createContext("Sidebar");

export function useSidebarProvider() {
  // 767px: la barra de celular usa `md:hidden` (se oculta desde 768px); con 768px quedaba un ancho sin menú ni campanita.
  const isMobile = useMediaQuery("(max-width: 767px)");
  const openMobile = ref(false);

  const _open = ref(true);
  const open = computed({
    get: () => _open.value,
    set: (value) => {
      _open.value = value;
      document.cookie = `${SIDEBAR_COOKIE_NAME}=${value}; path=/; max-age=${SIDEBAR_COOKIE_MAX_AGE}`;
    },
  });

  function setOpen(value) {
    open.value = value;
  }

  function setOpenMobile(value) {
    openMobile.value = value;
  }

  function toggleSidebar() {
    return isMobile.value
      ? (openMobile.value = !openMobile.value)
      : (open.value = !open.value);
  }

  const state = computed(() => (open.value ? "expanded" : "collapsed"));

  return {
    state,
    open,
    setOpen,
    containerClass: computed(() => (open.value ? "sidebar-expanded" : "sidebar-collapsed")),
    isMobile,
    openMobile,
    setOpenMobile,
    toggleSidebar,
  };
}

// Export components
export { default as Sidebar } from "./Sidebar.vue";
export { default as SidebarProvider } from "./SidebarProvider.vue";
export { default as SidebarTrigger } from "./SidebarTrigger.vue";
export { default as SidebarHeader } from "./SidebarHeader.vue";
export { default as SidebarFooter } from "./SidebarFooter.vue";
export { default as SidebarContent } from "./SidebarContent.vue";
export { default as SidebarInset } from "./SidebarInset.vue";
export { default as SidebarGroup } from "./SidebarGroup.vue";
export { default as SidebarGroupLabel } from "./SidebarGroupLabel.vue";
export { default as SidebarGroupContent } from "./SidebarGroupContent.vue";
export { default as SidebarMenu } from "./SidebarMenu.vue";
export { default as SidebarMenuItem } from "./SidebarMenuItem.vue";
export { default as SidebarMenuButton } from "./SidebarMenuButton.vue";
export { default as SidebarMenuSub } from "./SidebarMenuSub.vue";
export { default as SidebarMenuSubItem } from "./SidebarMenuSubItem.vue";
export { default as SidebarMenuSubButton } from "./SidebarMenuSubButton.vue";
export { default as SidebarRail } from "./SidebarRail.vue";
