import { h } from 'vue'
import { router } from '@inertiajs/vue3'
import { Checkbox } from '@/Components/ui/checkbox'
import { Button } from '@/Components/ui/button'
import { ArrowUpDown, MoreHorizontal, UserRound } from 'lucide-vue-next'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger
} from '@/Components/ui/dropdown-menu'

// Estados posibles: open | connecting | close (API), missing (ya no existe en la API), unknown (API sin respuesta).
export const STATUS = {
  open: { label: 'Conectado', cls: 'bg-emerald-50 text-emerald-700 ring-emerald-200', dot: 'bg-emerald-500' },
  connecting: { label: 'Conectando', cls: 'bg-amber-50 text-amber-700 ring-amber-200', dot: 'bg-amber-500' },
  close: { label: 'Desconectado', cls: 'bg-surface text-ink/70 ring-border', dot: 'bg-cacao/40' },
  missing: { label: 'No existe en la API', cls: 'bg-vino-subtle text-vino ring-vino/20', dot: 'bg-vino' },
  unknown: { label: 'Sin datos', cls: 'bg-surface text-ink/60 ring-border', dot: 'bg-cacao/30' },
}
// Texto para el nombre cuando la API aún no lo tiene.
const PENDING = { close: 'Sin vincular', connecting: 'Sin vincular', missing: 'Instancia eliminada' }

export const getColumns = ({ onEdit, onProfile }) => [
  {
    id: 'select',
    header: ({ table }) => h(Checkbox, {
      checked: table.getIsAllPageRowsSelected(),
      'onUpdate:checked': (value) => table.toggleAllPageRowsSelected(!!value),
      ariaLabel: 'Select all',
    }),
    cell: ({ row }) => h(Checkbox, {
      checked: row.getIsSelected(),
      'onUpdate:checked': (value) => row.toggleSelected(!!value),
      ariaLabel: 'Select row',
    }),
    enableSorting: false,
    enableHiding: false,
  },
  {
    accessorKey: 'profileName',
    header: ({ column }) => {
      return h(Button, {
        variant: 'ghost',
        onClick: () => column.toggleSorting(column.getIsSorted() === 'asc'),
        class: 'hover:bg-surface px-0 text-ink font-semibold',
      }, () => ['Nombre', h(ArrowUpDown, { class: 'ml-2 h-4 w-4' })])
    },
    cell: ({ row }) => {
      const name = row.getValue('profileName')
      const foto = row.original.profilePicUrl
      const avatar = foto
        ? h('img', { src: foto, alt: '', class: 'h-8 w-8 shrink-0 rounded-full object-cover ring-1 ring-border', referrerpolicy: 'no-referrer' })
        : h('div', { class: 'flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-surface-2 text-ink/40' }, h(UserRound, { class: 'h-4 w-4' }))
      const label = name
        ? h('div', { class: 'font-medium text-ink' }, name)
        : h('div', { class: 'text-ink/45 italic' }, PENDING[row.original.connectionStatus] || 'Sin nombre')
      return h('button', {
        type: 'button',
        class: 'flex items-center gap-3 text-left hover:opacity-80',
        title: 'Ver perfil',
        onClick: () => onProfile(row.original),
      }, [avatar, label])
    },
  },
  {
    accessorKey: 'ownerJid',
    header: 'Teléfono',
    cell: ({ row }) => {
      const phone = row.getValue('ownerJid')
      return phone
        ? h('div', { class: 'text-ink text-sm tabular-nums' }, `+${phone}`)
        : h('div', { class: 'text-ink/45 text-sm' }, '—')
    },
  },
  {
    accessorKey: 'name',
    header: 'Instancia',
    cell: ({ row }) => h('code', { class: 'text-ink/70 text-xs', title: row.getValue('name') }, row.getValue('name')),
  },
  {
    accessorKey: 'connectionStatus',
    header: 'Estado',
    cell: ({ row }) => {
      const st = STATUS[row.getValue('connectionStatus')] || STATUS.close
      return h('span', { class: `inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ${st.cls}` }, [
        h('span', { class: `h-1.5 w-1.5 rounded-full ${st.dot}` }),
        st.label,
      ])
    },
  },
  {
    id: 'actions',
    enableHiding: false,
    cell: ({ row }) => {
      const dispositivo = row.original
      const canConnect = !['missing', 'unknown'].includes(dispositivo.connectionStatus)

      return h(DropdownMenu, {}, {
        default: () => [
          h(DropdownMenuTrigger, { asChild: true }, {
            default: () => h(Button, { variant: 'ghost', class: 'h-8 w-8 p-0 text-ink/50 hover:text-vino hover:bg-surface' }, {
              default: () => [
                h('span', { class: 'sr-only' }, 'Abrir menú'),
                h(MoreHorizontal, { class: 'h-4 w-4' })
              ]
            })
          }),
          h(DropdownMenuContent, { align: 'end', class: 'bg-card border-border text-ink shadow-soft min-w-40' }, {
            default: () => [
              h(DropdownMenuItem, {
                class: 'focus:bg-surface focus:text-vino cursor-pointer',
                onClick: () => onProfile(dispositivo),
              }, {
                default: () => 'Ver perfil'
              }),
              ...(canConnect ? [
              h(DropdownMenuItem, {
                class: 'focus:bg-surface focus:text-vino cursor-pointer font-bold',
                onClick: () => {
                  if (dispositivo.connectionStatus === 'open') {
                    if (confirm('¿Estás seguro de desconectar este dispositivo?')) {
                      router.post(route('dispositivos.desconectar', dispositivo.name));
                    }
                  } else {
                    router.get(route('dispositivos.conectar', { instanceName: dispositivo.name }));
                  }
                }
              }, {
                default: () => dispositivo.connectionStatus === 'open' ? 'Desconectar' : 'Conectar'
              }),

              ...(dispositivo.connectionStatus === 'open' ? [
                h(DropdownMenuItem, {
                  class: 'focus:bg-surface focus:text-vino cursor-pointer',
                  onClick: () => router.get(route('estados', { instancia: dispositivo.name })),
                }, {
                  default: () => 'Publicar estado'
                }),
              ] : []),

              h(DropdownMenuSeparator, { class: 'bg-border' }),

              h(DropdownMenuItem, {
                class: 'focus:bg-surface focus:text-vino cursor-pointer',
                onClick: () => onEdit(dispositivo)
              }, {
                default: () => 'Editar dispositivo'
              }),
              ] : []),

              h(DropdownMenuItem, {
                class: 'focus:bg-red-50 focus:text-red-600 cursor-pointer',
                onClick: () => {
                  if (confirm('¿Eliminar definitivamente este dispositivo?')) {
                    router.delete(route('dispositivos.destroy', dispositivo.name));
                  }
                }
              }, {
                default: () => 'Eliminar'
              })
            ]
          })
        ]
      })
    },
  },
]
