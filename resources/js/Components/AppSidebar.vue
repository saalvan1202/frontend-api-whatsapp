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
} from 'lucide-vue-next';
import Whatsapp from '@/Icons/Whatsapp.vue';
import {
    Sidebar,
    SidebarContent,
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

// Un colaborador solo ve el chat y su perfil; el resto es del administrador de la cuenta.
const esAdmin = computed(() => usePage().props.auth.esAdmin);

const navegacionAdmin = [
    { name: 'Chat', href: route('chat'), icon: MessageCircle, current: route().current('chat') },
    { name: 'CRM', href: route('crm'), icon: KanbanSquare, current: route().current('crm*') },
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
];

const navegacionColaborador = computed(() => [
    { name: 'Chat', href: route('chat'), icon: MessageCircle, current: route().current('chat') },
    ...((usePage().props.auth.permisos || []).includes('crm.ver')
        ? [{ name: 'CRM', href: route('crm'), icon: KanbanSquare, current: route().current('crm*') }]
        : []),
    { name: 'Perfil', href: route('profile.edit'), icon: User, current: route().current('profile.edit') },
]);

const navigation = computed(() => (esAdmin.value ? navegacionAdmin : navegacionColaborador.value));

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
                <img
                    src="/images/brand/prime-code-logo.png"
                    alt="Prime Code"
                    class="h-12 w-auto object-contain group-data-[collapsible=icon]:hidden dark:hidden"
                >
                <img
                    src="/images/brand/prime-code-logo-dark.png"
                    alt="Prime Code"
                    class="hidden h-12 w-auto object-contain dark:block group-data-[collapsible=icon]:!hidden"
                >
                <img
                    src="/images/brand/prime-code-icon.png"
                    alt="Prime Code"
                    class="hidden size-8 object-contain group-data-[collapsible=icon]:block dark:!hidden"
                >
                <img
                    src="/images/brand/prime-code-icon-dark.png"
                    alt="Prime Code"
                    class="hidden size-8 object-contain dark:group-data-[collapsible=icon]:block"
                >
            </Link>
        </SidebarHeader>

        <!-- Navigation Section -->
        <SidebarContent class="mt-4">
            <!-- Plataforma (super admin) -->
            <SidebarGroup v-if="plataforma.length">
                <SidebarGroupLabel class="px-4 text-ink/40 font-semibold uppercase tracking-[0.18em] text-[10px]">
                    Super admin
                </SidebarGroupLabel>
                <SidebarGroupContent>
                    <SidebarMenu class="px-2 space-y-1">
                        <SidebarMenuItem v-for="item in plataforma" :key="item.name">
                            <SidebarMenuButton
                                as-child
                                :is-active="item.current"
                                class="text-ink/70 hover:bg-surface hover:text-ink transition-all duration-200 rounded-lg h-10 relative before:absolute before:-left-2 before:top-2 before:bottom-2 before:w-1 before:rounded-r-full before:bg-vino before:opacity-0 data-[active=true]:before:opacity-100 data-[active=true]:bg-vino-subtle data-[active=true]:text-vino data-[active=true]:font-semibold group-data-[collapsible=icon]:before:hidden"
                            >
                                <Link :href="item.href" class="flex items-center gap-3">
                                    <component :is="item.icon" class="size-5" />
                                    <span class="font-medium">{{ item.name }}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarGroupContent>
            </SidebarGroup>

            <SidebarGroup>
                <SidebarGroupLabel class="px-4 text-ink/40 font-semibold uppercase tracking-[0.18em] text-[10px]">
                    Menú Principal
                </SidebarGroupLabel>
                <SidebarGroupContent>
                    <SidebarMenu class="px-2 space-y-1">
                        <template v-for="item in navigation" :key="item.name">
                            <SidebarMenuItem v-if="!item.items">
                                <SidebarMenuButton 
                                    as-child 
                                    :is-active="item.current"
                                    class="text-ink/70 hover:bg-surface hover:text-ink transition-all duration-200 rounded-lg h-10 relative before:absolute before:-left-2 before:top-2 before:bottom-2 before:w-1 before:rounded-r-full before:bg-vino before:opacity-0 data-[active=true]:before:opacity-100 data-[active=true]:bg-vino-subtle data-[active=true]:text-vino data-[active=true]:font-semibold group-data-[collapsible=icon]:before:hidden"
                                >
                                    <Link :href="item.href" class="flex items-center gap-3">
                                        <component :is="item.icon" class="size-5" />
                                        <span class="font-medium">{{ item.name }}</span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>

                            <Collapsible v-else as-child :default-open="item.current" class="group/collapsible">
                                <SidebarMenuItem>
                                    <CollapsibleTrigger as-child>
                                        <SidebarMenuButton 
                                            class="text-ink/70 hover:bg-surface hover:text-ink transition-all duration-200 rounded-lg h-10 relative before:absolute before:-left-2 before:top-2 before:bottom-2 before:w-1 before:rounded-r-full before:bg-vino before:opacity-0 data-[active=true]:before:opacity-100 data-[active=true]:bg-vino-subtle data-[active=true]:text-vino data-[active=true]:font-semibold group-data-[collapsible=icon]:before:hidden"
                                            :is-active="item.current"
                                        >
                                            <component :is="item.icon" class="size-5" />
                                            <span class="font-medium">{{ item.name }}</span>
                                            <ChevronRight class="ml-auto size-4 transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90" />
                                        </SidebarMenuButton>
                                    </CollapsibleTrigger>
                                    <CollapsibleContent>
                                        <SidebarMenuSub class="border-l border-sidebar-border ml-4 pl-2 my-1">
                                            <SidebarMenuSubItem v-for="subItem in item.items" :key="subItem.title">
                                                <SidebarMenuSubButton as-child :is-active="subItem.current" class="text-ink/60 hover:text-vino hover:bg-surface transition-colors data-[active=true]:text-vino data-[active=true]:font-semibold data-[active=true]:bg-transparent">
                                                    <Link :href="subItem.url">
                                                        <span>{{ subItem.title }}</span>
                                                    </Link>
                                                </SidebarMenuSubButton>
                                            </SidebarMenuSubItem>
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
                <SidebarGroupLabel class="px-4 text-ink/40 font-semibold uppercase tracking-[0.18em] text-[10px]">
                    Recursos
                </SidebarGroupLabel>
                <SidebarGroupContent>
                    <SidebarMenu class="px-2 space-y-1">
                        <SidebarMenuItem v-for="item in resources" :key="item.name">
                            <SidebarMenuButton
                                as-child
                                :is-active="item.current"
                                class="text-ink/70 hover:bg-surface hover:text-ink transition-all duration-200 rounded-lg h-10 relative before:absolute before:-left-2 before:top-2 before:bottom-2 before:w-1 before:rounded-r-full before:bg-vino before:opacity-0 data-[active=true]:before:opacity-100 data-[active=true]:bg-vino-subtle data-[active=true]:text-vino data-[active=true]:font-semibold group-data-[collapsible=icon]:before:hidden"
                            >
                                <Link :href="item.href" class="flex items-center gap-3">
                                    <component :is="item.icon" class="size-5" />
                                    <span class="font-medium">{{ item.name }}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarGroupContent>
            </SidebarGroup>
        </SidebarContent>
    </Sidebar>
</template>
