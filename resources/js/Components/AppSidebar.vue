<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import {
    LayoutDashboard,
    ChevronRight,
    BookOpen,
    Blocks,
    MessageCircle,
    Users,
    Gauge,
    RadioTower,
    Building2,
    UserCog,
    KanbanSquare,
    BookUser,
    Smartphone,
    CircleDashed,
    Inbox,
    Plus,
    ChevronsUpDown,
    UserRound,
    Moon,
    Sun,
    LogOut,
    Bot,
} from 'lucide-vue-next';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import Notificaciones from '@/Components/Notificaciones.vue';
import MenuFlotante from '@/Components/MenuFlotante.vue';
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

// El administrador de la cuenta ve todo; un colaborador, el chat y lo que su área permita.
const esAdmin = computed(() => usePage().props.auth.esAdmin);

// Pipeline (CRM): la sección "Embudos" (hasta dos, con "+" para crear uno). La cola va aparte, como opción principal.
// La configuración de la cola se abre desde la propia cola ("Configurar la cola").
// El tablero recuerda el último embudo en sesión, así que el activo se lee de la página abierta.
const pipeline = computed(() => {
    const page = usePage();
    const menu = page.props.menuCrm;
    if (!menu) return null;

    const enTablero = page.component === 'Crm/Tablero';
    const items = [];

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

    const enCola = (enTablero && page.props.vista === 'cola') || route().current('crm.configuracion');
    return { name: 'Pipeline', href: '#', icon: KanbanSquare, current: route().current('crm*') && !enCola, items };
});

// Menú por secciones con subtítulo. El perfil está en el menú de usuario del pie.
const grupos = computed(() => {
    const chat = { name: 'Chat', href: route('chat'), icon: MessageCircle, current: route().current('chat') };
    // Cola de entrada: opción principal del CRM, antes del pipeline, con los casos que esperan.
    const page = usePage();
    const cola = page.props.menuCrm?.cola ? [{
        name: 'Cola de entrada',
        href: route('crm', { embudo: 'cola' }),
        icon: Inbox,
        badge: page.props.menuCrm.colaTotal || null,
        current: (page.component === 'Crm/Tablero' && page.props.vista === 'cola') || route().current('crm.configuracion'),
    }] : [];
    // Contactos: admin y áreas con "Ver contactos".
    const contactos = (page.props.auth.permisos || []).includes('contactos.ver')
        ? [{ name: 'Contactos', href: route('contactos'), icon: BookUser, current: route().current('contactos*') }]
        : [];
    const crm = [...cola, ...(pipeline.value ? [pipeline.value] : []), ...contactos];

    // Un colaborador solo ve el chat y, si su área lo permite, el pipeline.
    if (!esAdmin.value) {
        return [
            { titulo: 'WhatsApp', items: [chat] },
            ...(crm.length ? [{ titulo: 'CRM', items: crm }] : []),
        ];
    }

    return [
        { titulo: 'Menú principal', items: [{ name: 'Dashboard', href: route('dashboard'), icon: LayoutDashboard, current: route().current('dashboard') }] },
        { titulo: 'WhatsApp', items: [
            chat,
            { name: 'Dispositivos', href: route('dispositivos'), icon: Smartphone, current: route().current('dispositivos*') },
            { name: 'Estados', href: route('estados'), icon: CircleDashed, current: route().current('estados*') },
            { name: 'Agentes IA', href: route('agentes'), icon: Bot, current: route().current('agentes*') },
        ] },
        { titulo: 'CRM', items: [
            ...crm,
            { name: 'Equipo',
                href: '#',
                icon: Users,
                current: route().current('usuarios*') || route().current('roles*'),
                items: [
                    { title: 'Colaboradores', url: route('usuarios'), current: route().current('usuarios*') },
                    { title: 'Áreas y permisos', url: route('roles'), current: route().current('roles*') },
                ],
            },
        ] },
    ];
});

// Panel de la plataforma: solo el super admin.
const plataforma = computed(() => (usePage().props.auth.esSuperAdmin
    ? [
        { name: 'Panel general', href: route('super.panel'), icon: Gauge, current: route().current('super.panel') },
        { name: 'Usuarios', href: route('super.usuarios'), icon: UserCog, current: route().current('super.usuarios*') },
        { name: 'Canales', href: route('super.canales'), icon: RadioTower, current: route().current('super.canales*') },
        { name: 'WhatsApp Business', href: route('super.waba'), icon: Building2, current: route().current('super.waba*') },
        { name: 'Agentes de IA', href: route('super.agentes'), icon: Bot, current: route().current('super.agentes*') },
    ]
    : []));

const resources = computed(() => (esAdmin.value
    ? [
        { name: 'Integraciones', href: route('integraciones'), icon: Blocks, current: route().current('integraciones*') },
        { name: 'Documentación API', href: route('api-docs'), icon: BookOpen, current: route().current('api-docs') },
    ]
    : []));

</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar" class="border-r border-sidebar-border">
        <!-- Logo Section -->
        <SidebarHeader class="h-16 flex items-center justify-center flex-shrink-0 pt-3">
            <Link :href="esAdmin ? route('dashboard') : route('chat')" class="flex items-center justify-center w-full px-4 group-data-[collapsible=icon]:px-0">
                <ApplicationLogo show-text class="text-[28px] group-data-[collapsible=icon]:hidden" />
                <ApplicationLogo class="hidden text-[22px] group-data-[collapsible=icon]:inline-flex" />
            </Link>
        </SidebarHeader>

        <!-- Navigation Section -->
        <SidebarContent class="gap-0 pt-1">
            <!-- Plataforma (super admin) -->
            <SidebarGroup v-if="plataforma.length" class="py-1 group-data-[collapsible=icon]:[&:not(:first-child)]:mt-1 group-data-[collapsible=icon]:[&:not(:first-child)]:border-t group-data-[collapsible=icon]:[&:not(:first-child)]:border-sidebar-border group-data-[collapsible=icon]:[&:not(:first-child)]:pt-2">
                <SidebarGroupLabel class="mt-1.5 h-7 px-4 text-ink/45 font-normal uppercase tracking-[0.28em] text-[10px]">
                    Super admin
                </SidebarGroupLabel>
                <SidebarGroupContent>
                    <SidebarMenu class="px-2 space-y-0.5 group-data-[collapsible=icon]:px-0">
                        <SidebarMenuItem v-for="item in plataforma" :key="item.name">
                            <MenuFlotante :item="item">
                            <SidebarMenuButton
                                as-child
                                :is-active="item.current"
                                class="text-ink/70 hover:bg-surface hover:text-ink transition-all duration-200 rounded-lg h-9 relative before:absolute before:-left-2 before:top-2 before:bottom-2 before:w-1 before:rounded-r-full before:bg-vino before:opacity-0 data-[active=true]:before:opacity-100 data-[active=true]:bg-vino-subtle data-[active=true]:text-vino data-[active=true]:font-normal group-data-[collapsible=icon]:before:hidden group-data-[collapsible=icon]:!p-[7px] group-data-[collapsible=icon]:justify-center"
                            >
                                <Link :href="item.href" class="flex items-center gap-3">
                                    <component :is="item.icon" class="!size-[18px] shrink-0" />
                                    <span class="font-normal group-data-[collapsible=icon]:hidden">{{ item.name }}</span>
                                </Link>
                            </SidebarMenuButton>
                            </MenuFlotante>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarGroupContent>
            </SidebarGroup>

            <SidebarGroup v-for="grupo in grupos" :key="grupo.titulo" class="py-1 group-data-[collapsible=icon]:[&:not(:first-child)]:mt-1 group-data-[collapsible=icon]:[&:not(:first-child)]:border-t group-data-[collapsible=icon]:[&:not(:first-child)]:border-sidebar-border group-data-[collapsible=icon]:[&:not(:first-child)]:pt-2">
                <SidebarGroupLabel v-if="grupo.titulo" class="mt-1.5 h-7 px-4 text-ink/45 font-normal uppercase tracking-[0.28em] text-[10px]">
                    {{ grupo.titulo }}
                </SidebarGroupLabel>
                <SidebarGroupContent>
                    <SidebarMenu class="px-2 space-y-0.5 group-data-[collapsible=icon]:px-0">
                        <template v-for="item in grupo.items" :key="item.name">
                            <SidebarMenuItem v-if="!item.items">
                                <MenuFlotante :item="item">
                                <SidebarMenuButton
                                    as-child
                                    :is-active="item.current"
                                    class="text-ink/70 hover:bg-surface hover:text-ink transition-all duration-200 rounded-lg h-9 relative before:absolute before:-left-2 before:top-2 before:bottom-2 before:w-1 before:rounded-r-full before:bg-vino before:opacity-0 data-[active=true]:before:opacity-100 data-[active=true]:bg-vino-subtle data-[active=true]:text-vino data-[active=true]:font-normal group-data-[collapsible=icon]:before:hidden group-data-[collapsible=icon]:!p-[7px] group-data-[collapsible=icon]:justify-center"
                                >
                                    <Link :href="item.href" class="flex items-center gap-3">
                                        <component :is="item.icon" class="!size-[18px] shrink-0" />
                                        <span class="font-normal group-data-[collapsible=icon]:hidden">{{ item.name }}</span>
                                        <span v-if="item.badge" class="ml-auto rounded-full bg-amber-500 px-1.5 text-[11px] tabular-nums leading-[18px] text-white group-data-[collapsible=icon]:hidden">{{ item.badge }}</span>
                                    </Link>
                                </SidebarMenuButton>
                                </MenuFlotante>
                            </SidebarMenuItem>

                            <Collapsible v-else as-child :default-open="item.current" class="group/collapsible">
                                <SidebarMenuItem>
                                    <MenuFlotante :item="item">
                                    <CollapsibleTrigger as-child>
                                        <SidebarMenuButton
                                            class="text-ink/70 hover:bg-surface hover:text-ink transition-all duration-200 rounded-lg h-9 relative before:absolute before:-left-2 before:top-2 before:bottom-2 before:w-1 before:rounded-r-full before:bg-vino before:opacity-0 data-[active=true]:before:opacity-100 data-[active=true]:bg-vino-subtle data-[active=true]:text-vino data-[active=true]:font-normal group-data-[collapsible=icon]:before:hidden group-data-[collapsible=icon]:!p-[7px] group-data-[collapsible=icon]:justify-center"
                                            :is-active="item.current"
                                        >
                                            <component :is="item.icon" class="!size-[18px] shrink-0" />
                                            <span class="font-normal group-data-[collapsible=icon]:hidden">{{ item.name }}</span>
                                            <ChevronRight class="ml-auto size-4 group-data-[collapsible=icon]:hidden transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90" />
                                        </SidebarMenuButton>
                                    </CollapsibleTrigger>
                                    </MenuFlotante>
                                    <CollapsibleContent>
                                        <SidebarMenuSub class="border-l border-sidebar-border ml-4 pl-2 my-1">
                                            <template v-for="subItem in item.items" :key="subItem.seccion || subItem.url + subItem.title">
                                                <!-- Subtítulo de sección (p. ej. "Embudos") -->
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
            <SidebarGroup v-if="resources.length" class="py-1 group-data-[collapsible=icon]:[&:not(:first-child)]:mt-1 group-data-[collapsible=icon]:[&:not(:first-child)]:border-t group-data-[collapsible=icon]:[&:not(:first-child)]:border-sidebar-border group-data-[collapsible=icon]:[&:not(:first-child)]:pt-2">
                <SidebarGroupLabel class="mt-1.5 h-7 px-4 text-ink/45 font-normal uppercase tracking-[0.28em] text-[10px]">
                    Recursos
                </SidebarGroupLabel>
                <SidebarGroupContent>
                    <SidebarMenu class="px-2 space-y-0.5 group-data-[collapsible=icon]:px-0">
                        <SidebarMenuItem v-for="item in resources" :key="item.name">
                            <MenuFlotante :item="item">
                            <SidebarMenuButton
                                as-child
                                :is-active="item.current"
                                class="text-ink/70 hover:bg-surface hover:text-ink transition-all duration-200 rounded-lg h-9 relative before:absolute before:-left-2 before:top-2 before:bottom-2 before:w-1 before:rounded-r-full before:bg-vino before:opacity-0 data-[active=true]:before:opacity-100 data-[active=true]:bg-vino-subtle data-[active=true]:text-vino data-[active=true]:font-normal group-data-[collapsible=icon]:before:hidden group-data-[collapsible=icon]:!p-[7px] group-data-[collapsible=icon]:justify-center"
                            >
                                <Link :href="item.href" class="flex items-center gap-3">
                                    <component :is="item.icon" class="!size-[18px] shrink-0" />
                                    <span class="font-normal group-data-[collapsible=icon]:hidden">{{ item.name }}</span>
                                </Link>
                            </SidebarMenuButton>
                            </MenuFlotante>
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

                <!-- Campanita (en celular va en la barra superior) -->
                <Notificaciones v-if="!isMobile" lado="right" />

                <SidebarTrigger class="hidden size-9 shrink-0 rounded-full text-ink/55 hover:bg-surface hover:text-ink md:inline-flex" title="Contraer o expandir el menú" />
            </div>
        </SidebarFooter>
    </Sidebar>
</template>
