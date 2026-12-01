import { h } from 'vue'
import { router } from '@inertiajs/vue3'
import { Checkbox } from '@/Components/ui/checkbox'
import { Button } from '@/Components/ui/button'
import { ArrowUpDown, MoreHorizontal } from 'lucide-vue-next'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger
} from '@/Components/ui/dropdown-menu'

export const getColumns = ({ onEdit }) => [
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
    accessorKey: 'nombre',
    header: ({ column }) => {
      return h(Button, {
        variant: 'ghost',
        onClick: () => column.toggleSorting(column.getIsSorted() === 'asc'),
        class: 'hover:bg-accent/10 px-0 text-accent',
      }, () => ['Nombre', h(ArrowUpDown, { class: 'ml-2 h-4 w-4' })])
    },
    cell: ({ row }) => h('div', { class: 'font-light text-black' }, row.getValue('nombre')),
  },
  {
    accessorKey: 'estado',
    header: 'Estado',
    cell: ({ row }) => {
      const connectionStatus = row.getValue('estado')
      const color = connectionStatus === 'A' ? 'bg-[#2da800]' : 'bg-red-500'
      return h('div', { class: 'flex items-center gap-2' }, [
        h('span', { class: `h-2 w-2 rounded-full ${connectionStatus === 'A' ? 'bg-green-500' : 'bg-red-500'}` }),
        h('span', { class: 'capitalize font-light text-black' }, connectionStatus == 'A' ? 'Activo' : 'Inactivo')
      ])
    },
  },
  {
    accessorKey: 'created_at',
    header: 'Actualizado',
    cell: ({ row }) => h('div', { class: 'font-light text-black text-sm' }, row.getValue('created_at') || 'N/A'),
  },
  {
    accessorKey: 'updated_at',
    header: 'Creado',
    cell: ({ row }) => h('div', { class: 'font-light text-black text-sm' }, row.getValue('updated_at') || 'N/A'),
  },
  {
    id: 'actions',
    enableHiding: false,
    cell: ({ row }) => {
      const dispositivo = row.original

      return h(DropdownMenu, {}, {
        default: () => [
          h(DropdownMenuTrigger, { asChild: true }, {
            default: () => h(Button, { variant: 'ghost', class: 'h-8 w-8 p-0 text-slate-500 hover:text-accent hover:bg-slate-100' }, {
              default: () => [
                h('span', { class: 'sr-only' }, 'Abrir menú'),
                h(MoreHorizontal, { class: 'h-4 w-4' })
              ]
            })
          }),
          h(DropdownMenuContent, { align: 'end', class: 'bg-white border-slate-200 text-slate-700 shadow-lg min-w-40' }, {
            default: () => [
              // h(DropdownMenuItem, {
              //   class: 'focus:bg-slate-50 focus:text-accent cursor-pointer font-bold',
              //   onClick: () => {
              //     if (dispositivo.connectionStatus === 'open') {
              //       if (confirm('¿Estás seguro de desconectar este dispositivo?')) {
              //         router.post(route('dispositivos.desconectar', dispositivo.name));
              //       }
              //     } else {
              //       router.get(route('dispositivos.conectar', { instanceName: dispositivo.name }));
              //     }
              //   }
              // }, {
              //   default: () => dispositivo.connectionStatus === 'open' ? 'Desconectar' : 'Conectar'
              // }),

              h(DropdownMenuSeparator, { class: 'bg-slate-100' }),

              h(DropdownMenuItem, {
                class: 'focus:bg-slate-50 focus:text-accent cursor-pointer',
                onClick: () => onEdit(dispositivo)
              }, {
                default: () => 'Editar'
              }),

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
