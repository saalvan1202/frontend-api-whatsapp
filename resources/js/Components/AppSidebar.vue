<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { 
    LayoutDashboard, 
    User, 
    ChevronRight,
    Shield,
    BookOpen,
    MessageCircle,
    Users,
    Gauge,
    RadioTower,
    Building2,
    UserCog,
    KanbanSquare,
    Inbox,
    Settings2,
    Plus,
    ChevronsUpDown,
    UserRound,
    Moon,
    Sun,
    LogOut,
} from 'lucide-vue-next';
import Whatsapp from '@/Icons/Whatsapp.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarTrigger,
    useSidebar,
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubItem,
    SidebarMenuSubButton,
} from '@/Components/ui/sidebar';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/Components/ui/collapsible';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { isDark, toggleTheme } from '@/composables/useTheme';
import { color as colorCrm } from '@/Pages/Crm/util';

// Usuario del pie del menú (perfil, tema y cerrar sesión)
const usuario = computed(() => usePage().props.auth.user);
const inicial = computed(() => (usuario.value?.name || '?').charAt(0).toUpperCase());
const { isMobile, state } = useSidebar();

// Un colaborador solo ve el chat y su perfil; el resto es del administrador de la cuenta.
const esAdmin = computed(() => usePage().props.auth.esAdmin);

// Pipeline (CRM): sección "Embudos" (hasta dos embudos y la cola de entrada) y sección "Configuración".
// El tablero recuerda el último embudo en sesión, así que el activo se lee de la página abierta.
const pipeline = computed(() => {
    const page = usePage();
    const menu = page.props.menuCrm;
    if (!menu) return null;

    const enTablero = page.component === 'Crm/Tablero';
    const items = [];
    if (menu.cola) {
        items.push({ title: 'Cola de entrada', url: route('crm', { embudo: 'cola' }), icono: Inbox, current: enTablero && page.props.vista === 'cola' });
    }
    // El "+" abre el formulario de nuevo embudo en el tablero.
    items.push({ seccion: 'Embudos', accion: menu.configurar ? { url: route('crm', { nuevo: 1 }), titulo: 'Nuevo embudo' } : null });
    menu.embudos.forEach((e) => items.push({
        title: e.nombre,
        url: route('crm', { embudo: e.id }),
        color: e.color,
        current: enTablero && page.props.vista !== 'cola' && page.props.embudo?.id === e.id,
    }));
    if (menu.totalEmbudos > menu.embudos.length) {
        items.push({ title: `Ver los ${menu.totalEmbudos} embudos`, url: route('crm'), tenue: true, current: false });
    }
    if (!menu.embudos.length) {
        items.push({ title: 'Aún no hay embudos', url: menu.configurar ? route('crm', { nuevo: 1 }) : route('crm'), tenue: true, current: false });
    }
    if (menu.configurar) {
        items.push({ seccion: 'Configuración' });
        items.push({ title: 'Cola de entrada', url: route('crm.configuracion'), icono: Settings2, current: route().current('crm.configuracion') });
    }

    return { name: 'Pipeline', href: '#', icon: KanbanSquare, current: route().current('crm*'), items };
});

const navegacionAdmin = computed(() => [
    { name: 'Chat', href: route('chat'), icon: MessageCircle, current: route().current('chat') },
    ...(pipeline.value ? [pipeline.value] : []),
    { name: 'Dashboard', href: route('dashboard'), icon: LayoutDashboard, current: route().current('dashboard') },
    { name: 'Equipo',
        href: '#',
        icon: Users,
        current: route().current('usuarios*') || route().current('roles*'),
        items: [
            { title: 'Colaboradores', url: route('usuarios'), current: route().current('usuarios*') },
            { title: 'Áreas y permisos', url: route('roles'), current: route().current('roles*') },
        ],
    },
    { name: 'API Whatsapp',
        href: '#', 
        icon: Whatsapp, 
        current: route().current('dispositivos*') || route().current('estados*'),
        items:[
            {
                title:"Dispositivos",
                url: route('dispositivos'),
                current: route().current('dispositivos*')
            },
            {
                title:"Estados",
                url: route('estados'),
                current: route().current('estados*')
            }
        ] 
    },
    { name: 'Perfil', href: route('profile.edit'), icon: User, current: route().current('profile.edit') },
]);

const navegacionColaborador = computed(() => [
    { name: 'Chat', href: route('chat'), icon: MessageCircle, current: route().current('chat') },
    ...(pipeline.value ? [pipeline.value] : []),
    { name: 'Perfil', href: route('profile.edit'), icon: User, current: route().current('profile.edit') },
]);

const navigation = computed(() => (esAdmin.value ? navegacionAdmin.value : navegacionColaborador.value));

// Panel de la plataforma: solo el super admin.
const plataforma = computed(() => (usePage().props.auth.esSuperAdmin
    ? [
        { name: 'Panel general', href: route('super.panel'), icon: Gauge, current: route().current('super.panel') },
        { name: 'Usuarios', href: route('super.usuarios'), icon: UserCog, current: route().current('super.usuarios*') },
        { name: 'Canales', href: route('super.canales'), icon: RadioTower, current: route().current('super.canales*') },
        { name: 'WhatsApp Business', href: route('super.waba'), icon: Building2, current: route().current('super.waba*') },
    ]
    : []));

const resources = computed(() => (esAdmin.value
    ? [{ name: 'Documentación API', href: route('api-docs'), icon: BookOpen, current: route().current('api-docs') }]
    : []));

</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar" class="border-r border-sidebar-border">
        <!-- Logo Section -->
        <SidebarHeader class="h-20 flex items-center justify-center flex-shrink-0">
            <Link :href="esAdmin ? route('dashboard') : route('chat')" class="flex items-center justify-center w-full px-4 group-data-[collapsible=icon]:px-0">
                <ApplicationLogo show-text class="text-[28px] group-data-[collapsible=icon]:hidden" />
                <ApplicationLogo class="hidden text-[26px] group-data-[collapsible=icon]:inline-flex" />
            </Link>
        </SidebarHeader>

        <!-- Navigation Section -->
        <SidebarContent class="mt-4">
            <!-- Plataforma (super admin) -->
            <SidebarGroup v-if="plataforma.length">
                <SidebarGroupLabel class="px-4 text-ink/45 font-normal uppercase tracking-[0.28em] text-[10px]">
                    Super admin
                </SidebarGroupLabel>
                <SidebarGroupContent>
                    <SidebarMenu class="px-2 space-y-1">
                        <SidebarMenuItem v-for="item in plataforma" :key="item.name">
                            <SidebarMenuButton
                                as-child
                                :is-active="item.current"
                                class="text-ink/70 hover:bg-surface hover:text-ink transition-all duration-200 rounded-lg h-10 relative before:absolute before:-left-2 before:top-2 before:bottom-2 before:w-1 before:rounded-r-full before:bg-vino before:opacity-0 data-[active=true]:before:opacity-100 data-[active=true]:bg-vino-subtle data-[active=true]:text-vino data-[active=true]:font-normal group-data-[collapsible=icon]:before:hidden"
                            >
                                <Link :href="item.href" class="flex items-center gap-3">
                                    <component :is="item.icon" class="size-5" />
                                    <span class="font-normal">{{ item.name }}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarGroupContent>
            </SidebarGroup>

            <SidebarGroup>
                <SidebarGroupLabel class="px-4 text-ink/45 font-normal uppercase tracking-[0.28em] text-[10px]">
                    Menú Principal
                </SidebarGroupLabel>
                <SidebarGroupContent>
                    <SidebarMenu class="px-2 space-y-1">
                        <template v-for="item in navigation" :key="item.name">
                            <SidebarMenuItem v-if="!item.items">
                                <SidebarMenuButton 
                                    as-child 
                                    :is-active="item.current"
                                    class="text-ink/70 hover:bg-surface hover:text-ink transition-all duration-200 rounded-lg h-10 relative before:absolute before:-left-2 before:top-2 before:bottom-2 before:w-1 before:rounded-r-full before:bg-vino before:opacity-0 data-[active=true]:before:opacity-100 data-[active=true]:bg-vino-subtle data-[active=true]:text-vino data-[active=true]:font-normal group-data-[collapsible=icon]:before:hidden"
                                >
                                    <Link :href="item.href" class="flex items-center gap-3">
                                        <component :is="item.icon" class="size-5" />
                                        <span class="font-normal">{{ item.name }}</span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>

                            <Collapsible v-else as-child :default-open="item.current" class="group/collapsible">
                                <SidebarMenuItem>
                                    <CollapsibleTrigger as-child>
                                        <SidebarMenuButton 
                                            class="text-ink/70 hover:bg-surface hover:text-ink transition-all duration-200 rounded-lg h-10 relative before:absolute before:-left-2 before:top-2 before:bottom-2 before:w-1 before:rounded-r-full before:bg-vino before:opacity-0 data-[active=true]:before:opacity-100 data-[active=true]:bg-vino-subtle data-[active=true]:text-vino data-[active=true]:font-normal group-data-[collapsible=icon]:before:hidden"
                                            :is-active="item.current"
                                        >
                                            <component :is="item.icon" class="size-5" />
                                            <span class="font-normal">{{ item.name }}</span>
                                            <ChevronRight class="ml-auto size-4 transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90" />
                                        </SidebarMenuButton>
                                    </CollapsibleTrigger>
                                    <CollapsibleContent>
                                        <SidebarMenuSub class="border-l border-sidebar-border ml-4 pl-2 my-1">
                                            <template v-for="subItem in item.items" :key="subItem.seccion || subItem.url + subItem.title">
                                                <!-- Subtítulo de sección (p. ej. "Embudos", "Configuración") -->
                                                <li v-if="subItem.seccion" class="flex list-none items-center justify-between px-2 pb-1 pt-2.5 text-[9.5px] uppercase tracking-[0.26em] text-ink/40 first:pt-1">
                                                    {{ subItem.seccion }}
                                                    <Link
                                                        v-if="subItem.accion"
                                                        :href="subItem.accion.url"
                                                        class="-mr-1 flex size-5 items-center justify-center rounded-full text-ink/50 transition hover:bg-vino-subtle hover:text-vino"
                                                        :title="subItem.accion.titulo"
                                                        :aria-label="subItem.accion.titulo"
                                                    ><Plus class="size-3.5" /></Link>
                                                </li>
                                                <SidebarMenuSubItem v-else>
                                                    <SidebarMenuSubButton as-child :is-active="subItem.current" class="text-ink/60 hover:text-vino hover:bg-surface transition-colors data-[active=true]:text-vino data-[active=true]:font-normal data-[active=true]:bg-transparent" :class="{ 'text-ink/45 text-xs': subItem.tenue }">
                                                        <Link :href="subItem.url" class="flex min-w-0 items-center gap-2">
                                                            <span v-if="subItem.color" class="size-2 shrink-0 rounded-full" :class="colorCrm(subItem.color).dot"></span>
                                                            <component :is="subItem.icono" v-else-if="subItem.icono" class="size-3.5 shrink-0 text-ink/45" />
                                                            <span class="truncate">{{ subItem.title }}</span>
                                                        </Link>
                                                    </SidebarMenuSubButton>
                                                </SidebarMenuSubItem>
                                            </template>
                                        </SidebarMenuSub>
                                    </CollapsibleContent>
                                </SidebarMenuItem>
                            </Collapsible>
                        </template>
                    </SidebarMenu>
                </SidebarGroupContent>
            </SidebarGroup>

            <!-- Resources Group -->
            <SidebarGroup v-if="resources.length">
                <SidebarGroupLabel class="px-4 text-ink/45 font-normal uppercase tracking-[0.28em] text-[10px]">
                    Recursos
                </SidebarGroupLabel>
                <SidebarGroupContent>
                    <SidebarMenu class="px-2 space-y-1">
                        <SidebarMenuItem v-for="item in resources" :key="item.name">
                            <SidebarMenuButton
                                as-child
                                :is-active="item.current"
                                class="text-ink/70 hover:bg-surface hover:text-ink transition-all duration-200 rounded-lg h-10 relative before:absolute before:-left-2 before:top-2 before:bottom-2 before:w-1 before:rounded-r-full before:bg-vino before:opacity-0 data-[active=true]:before:opacity-100 data-[active=true]:bg-vino-subtle data-[active=true]:text-vino data-[active=true]:font-normal group-data-[collapsible=icon]:before:hidden"
                            >
                                <Link :href="item.href" class="flex items-center gap-3">
                                    <component :is="item.icon" class="size-5" />
                                    <span class="font-normal">{{ item.name }}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarGroupContent>
            </SidebarGroup>
        </SidebarContent>

        <!-- Pie fijo: usuario con su menú y el botón para contraer el menú lateral -->
        <SidebarFooter class="border-t border-sidebar-border p-3 group-data-[collapsible=icon]:px-1.5">
            <div class="flex items-center gap-1.5 group-data-[collapsible=icon]:flex-col-reverse group-data-[collapsible=icon]:gap-2">
                <DropdownMenu>
                    <DropdownMenuTrigger
                        class="flex min-w-0 flex-1 items-center gap-3 rounded-xl p-1.5 text-left outline-none transition hover:bg-surface focus-visible:ring-2 focus-visible:ring-ring data-[state=open]:bg-surface group-data-[collapsible=icon]:flex-none group-data-[collapsible=icon]:p-0"
                        aria-label="Menú de usuario"
                    >
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-pino text-sm font-medium text-white dark:bg-brote dark:text-abismo">{{ inicial }}</span>
                        <span class="min-w-0 flex-1 group-data-[collapsible=icon]:hidden">
                            <span class="block truncate text-sm text-ink">{{ usuario?.name }}</span>
                            <span class="block truncate text-xs text-ink/50">{{ usuario?.email }}</span>
                        </span>
                        <ChevronsUpDown class="size-4 shrink-0 text-ink/40 group-data-[collapsible=icon]:hidden" />
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        :side="isMobile ? 'top' : 'right'"
                        align="end"
                        :side-offset="state === 'collapsed' ? 14 : 18"
                        class="w-60 rounded-2xl border-border bg-popover p-1.5 text-ink shadow-soft"
                    >
                        <div class="flex items-center gap-3 px-2.5 py-2">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-pino text-sm font-medium text-white dark:bg-brote dark:text-abismo">{{ inicial }}</span>
                            <span class="min-w-0">
                                <span class="block truncate text-sm text-ink">{{ usuario?.name }}</span>
                                <span class="block truncate text-xs text-ink/50">{{ usuario?.email }}</span>
                            </span>
                        </div>
                        <DropdownMenuSeparator class="bg-border" />
                        <DropdownMenuItem as-child class="cursor-pointer rounded-lg px-2.5 py-2 text-sm font-normal text-ink/80 focus:bg-surface focus:text-ink">
                            <Link :href="route('profile.edit')" class="flex items-center gap-2.5">
                                <UserRound class="size-4 text-ink/50" /> Ir a mi perfil
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem class="cursor-pointer gap-2.5 rounded-lg px-2.5 py-2 text-sm font-normal text-ink/80 focus:bg-surface focus:text-ink" @select.prevent="toggleTheme()">
                            <Sun v-if="isDark" class="size-4 text-ink/50" />
                            <Moon v-else class="size-4 text-ink/50" />
                            {{ isDark ? 'Modo claro' : 'Modo oscuro' }}
                        </DropdownMenuItem>
                        <DropdownMenuSeparator class="bg-border" />
                        <DropdownMenuItem as-child class="cursor-pointer rounded-lg px-2.5 py-2 text-sm font-normal text-ink/60 focus:bg-surface focus:text-ink">
                            <Link :href="route('logout')" method="post" as="button" class="flex w-full items-center gap-2.5 text-left">
                                <LogOut class="size-4 text-ink/45" /> Cerrar sesión
                            </Link>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>

                <SidebarTrigger class="hidden size-9 shrink-0 rounded-full text-ink/55 hover:bg-surface hover:text-ink md:inline-flex" title="Contraer o expandir el menú" />
            </div>
        </SidebarFooter>
    </Sidebar>
</template>
