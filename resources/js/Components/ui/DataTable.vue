<script setup lang="ts" generic="TData, TValue">
import type { 
    ColumnDef, 
    ColumnFiltersState,
    SortingState,
    VisibilityState,
} from '@tanstack/vue-table'
import {
    FlexRender,
    getCoreRowModel,
    getFilteredRowModel,
    getPaginationRowModel,
    getSortedRowModel,
    useVueTable,
} from '@tanstack/vue-table'
import { ref } from 'vue'
import { valueUpdater } from './table/utils'

import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table'
import { Button } from '@/Components/ui/button'
import { Input } from '@/Components/ui/input'
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu'
import { ChevronDown } from 'lucide-vue-next'

const props = defineProps<{
    columns: ColumnDef<TData, TValue>[]
    data: TData[]
    filterKey?: string
}>()

const sorting = ref<SortingState>([])
const columnFilters = ref<ColumnFiltersState>([])
const columnVisibility = ref<VisibilityState>({})
const rowSelection = ref({})

const table = useVueTable({
    get data() { return props.data },
    get columns() { return props.columns },
    getCoreRowModel: getCoreRowModel(),
    getPaginationRowModel: getPaginationRowModel(),
    getSortedRowModel: getSortedRowModel(),
    getFilteredRowModel: getFilteredRowModel(),
    onSortingChange: updaterOrValue => valueUpdater(updaterOrValue, sorting),
    onColumnFiltersChange: updaterOrValue => valueUpdater(updaterOrValue, columnFilters),
    onColumnVisibilityChange: updaterOrValue => valueUpdater(updaterOrValue, columnVisibility),
    onRowSelectionChange: updaterOrValue => valueUpdater(updaterOrValue, rowSelection),
    state: {
        get sorting() { return sorting.value },
        get columnFilters() { return columnFilters.value },
        get columnVisibility() { return columnVisibility.value },
        get rowSelection() { return rowSelection.value },
    },
})
</script>

<template>
    <div class="w-full">
        <div class="flex items-center py-4 gap-2">
            <Input
                v-if="filterKey"
                class="max-w-sm bg-white border-slate-200 text-slate-900 transition-all focus:border-accent focus:ring-accent"
                :placeholder="`Filtrar ${filterKey}...`"
                :model-value="table.getColumn(filterKey)?.getFilterValue() as string"
                @update:model-value="table.getColumn(filterKey)?.setFilterValue($event)"
            />
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button variant="outline" class="ml-auto border-slate-200 bg-white text-slate-700 hover:bg-slate-50 hover:text-accent transition-colors">
                        Columnas <ChevronDown class="ml-2 h-4 w-4" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="bg-white border-slate-200 text-slate-700">
                    <DropdownMenuCheckboxItem
                        v-for="column in table.getAllColumns().filter((column) => column.getCanHide())"
                        :key="column.id"
                        class="capitalize focus:bg-slate-50 focus:text-accent"
                        :checked="column.getIsVisible()"
                        @update:checked="(value) => column.toggleVisibility(!!value)"
                    >
                        {{ column.id }}
                    </DropdownMenuCheckboxItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white overflow-hidden shadow-sm">
            <Table>
                <TableHeader class="bg-slate-50/50 border-b border-slate-200">
                    <TableRow v-for="headerGroup in table.getHeaderGroups()" :key="headerGroup.id" class="hover:bg-transparent border-slate-200">
                        <TableHead v-for="header in headerGroup.headers" :key="header.id" class="text-black font-extrabold uppercase tracking-wider text-[11px] py-2">
                            <FlexRender
                                v-if="!header.isPlaceholder"
                                :render="header.column.columnDef.header"
                                :props="header.getContext()"
                            />
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <template v-if="table.getRowModel().rows?.length">
                        <TableRow
                            v-for="row in table.getRowModel().rows"
                            :key="row.id"
                            :data-state="row.getIsSelected() && 'selected'"
                            class="border-slate-100 hover:bg-slate-50/50 transition-colors group"
                        >
                            <TableCell v-for="cell in row.getVisibleCells()" :key="cell.id" class="text-black group-hover:text-black py-2 font-light text-sm">
                                <FlexRender :render="cell.column.columnDef.cell" :props="cell.getContext()" />
                            </TableCell>
                        </TableRow>
                    </template>

                    <TableRow v-else>
                        <TableCell
                            :colspan="columns.length"
                            class="h-32 text-center text-muted-foreground"
                        >
                            No hay resultados.
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>

        <div class="flex items-center justify-end space-x-2 py-4">
            <div class="flex-1 text-sm text-muted-foreground">
                {{ table.getFilteredSelectedRowModel().rows.length }} de
                {{ table.getFilteredRowModel().rows.length }} fila(s) seleccionadas.
            </div>
            <div class="space-x-2">
                <Button
                    variant="outline"
                    size="sm"
                    class="border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                    :disabled="!table.getCanPreviousPage()"
                    @click="table.previousPage()"
                >
                    Anterior
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    class="border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                    :disabled="!table.getCanNextPage()"
                    @click="table.nextPage()"
                >
                    Siguiente
                </Button>
            </div>
        </div>
    </div>
</template>
