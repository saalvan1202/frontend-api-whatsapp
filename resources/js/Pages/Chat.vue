<template>
    <Head :title="noLeidosTotal ? `(${noLeidosTotal}) Chat` : 'Chat'" />

    <AuthenticatedLayout completo>

        <!-- Sin dispositivos -->
        <div v-if="!instancia" class="flex h-[calc(100svh-3.5rem)] flex-col items-center justify-center gap-3 p-6 text-center md:h-svh">
            <MessageCircle class="size-12 text-ink/30" />
            <p class="text-lg font-semibold text-ink">
                {{ !apiOnline ? 'La API de WhatsApp no responde' : esAdmin ? 'Aún no tienes dispositivos' : 'Aún no tienes números asignados' }}
            </p>
            <p class="max-w-sm text-sm text-ink/60">
                {{ !apiOnline ? 'Revisa que la API esté encendida y vuelve a cargar la página.'
                    : esAdmin ? 'Conecta un número de WhatsApp para empezar a chatear.'
                    : 'Pide al administrador de la cuenta que te dé acceso a un número.' }}
            </p>
            <Link v-if="apiOnline && esAdmin" :href="route('dispositivos')" class="rounded-full bg-vino px-4 py-2 text-sm font-semibold text-white hover:bg-vino-hover">Ir a dispositivos</Link>
        </div>

        <div v-else class="flex h-[calc(100svh-3.5rem)] overflow-hidden bg-surface md:h-svh">
            <!-- ═════ Panel izquierdo: chats, contactos y estados ═════ -->
            <aside
                class="flex w-full shrink-0 flex-col border-r border-border bg-card md:w-[22rem] lg:w-[24rem]"
                :class="{ 'hidden md:flex': activo }"
            >
                <div v-if="dispositivoActual?.estado !== 'open'" class="flex items-center gap-2 bg-amber-50 px-4 py-2 text-xs text-amber-800">
                    <AlertTriangle class="size-4 shrink-0" />
                    El dispositivo está desconectado: no llegarán mensajes nuevos.
                    <Link v-if="esAdmin" :href="route('dispositivos.conectar', instancia)" class="ml-auto font-semibold underline">Conectar</Link>
                </div>

                <!-- Título, área del colaborador y número (antes en la barra superior) -->
                <div class="flex items-center gap-2 px-4 pt-4">
                    <h1 class="text-xl font-normal text-ink">Chat</h1>
                    <span v-if="!esAdmin && $page.props.auth.area" class="rounded-full bg-vino-subtle px-2.5 py-0.5 text-xs font-medium text-vino">{{ $page.props.auth.area }}</span>
                    <select
                        v-if="dispositivos.length > 1"
                        :value="instancia"
                        class="ml-auto min-w-0 max-w-[13rem] truncate rounded-full border-border bg-surface py-1.5 pl-3 pr-8 text-xs text-ink focus:border-vino focus:ring-vino/30"
                        title="Número de WhatsApp"
                        @change="cambiarInstancia($event.target.value)"
                    >
                        <option v-for="d in dispositivos" :key="d.instancia" :value="d.instancia">
                            {{ d.nombre || d.instancia }}{{ d.numero ? ` · +${d.numero}` : '' }}{{ d.estado !== 'open' ? ' (desconectado)' : '' }}
                        </option>
                    </select>
                </div>

                <!-- Pestañas -->
                <div class="flex gap-1 px-3 pt-3">
                    <button
                        v-for="t in pestanas"
                        :key="t.id"
                        type="button"
                        class="flex flex-1 items-center justify-center gap-1.5 rounded-xl py-2 text-sm font-semibold transition"
                        :class="tab === t.id ? 'bg-vino-subtle text-vino' : 'text-ink/60 hover:bg-surface'"
                        @click="cambiarTab(t.id)"
                    >
                        <component :is="t.icono" class="size-4" />
                        {{ t.texto }}
                        <span v-if="t.id === 'chats' && chatsNoLeidos" class="rounded-full bg-vino px-1.5 text-[10px] text-white">{{ chatsNoLeidos }}</span>
                    </button>
                </div>

                <!-- Buscador -->
                <div v-if="tab !== 'estados'" class="p-3">
                    <div class="relative">
                        <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink/40" />
                        <input
                            v-model="busqueda"
                            type="search"
                            :placeholder="tab === 'chats' ? 'Buscar chat o mensaje' : 'Buscar contacto o número'"
                            class="w-full rounded-xl border-0 bg-surface py-2 pl-9 pr-3 text-sm text-ink placeholder:text-ink/40 focus:ring-2 focus:ring-vino/30"
                        />
                    </div>
                    <div v-if="tab === 'chats'" class="mt-2 flex flex-wrap gap-1.5">
                        <button
                            v-for="f in filtros"
                            :key="f[0]"
                            type="button"
                            class="rounded-full px-3 py-1 text-xs font-semibold transition"
                            :class="filtro === f[0] ? 'bg-vino text-white' : 'bg-surface text-ink/70 hover:bg-surface-2'"
                            @click="filtro = f[0]"
                        >{{ f[1] }}</button>
                    </div>
                </div>

                <!-- Lista de chats -->
                <div v-if="tab === 'chats'" class="flex-1 overflow-y-auto">
                    <p v-if="cargandoChats && !chats.length" class="p-6 text-center text-sm text-ink/50">Cargando chats…</p>
                    <p v-else-if="!chatsFiltrados.length" class="p-6 text-center text-sm text-ink/50">
                        {{ busqueda ? 'Sin resultados.' : veTodo ? 'No hay chats.' : 'No tienes chats derivados. Aparecerán aquí cuando te deriven uno.' }}
                        <button v-if="busqueda && esNumero && puede('contactos.ver')" type="button" class="mt-2 block w-full font-semibold text-vino hover:underline" @click="chatConNumero">
                            Escribir a +{{ busquedaNumero }}
                        </button>
                    </p>
                    <button
                        v-for="c in chatsVisibles"
                        :key="c.jid"
                        type="button"
                        class="flex w-full items-center gap-3 px-3 py-2.5 text-left transition hover:bg-surface"
                        :class="{ 'bg-vino-subtle hover:bg-vino-subtle': activo?.jid === c.jid }"
                        @click="abrirChat(c)"
                    >
                        <Avatar :foto="c.foto" :nombre="c.nombre" :clave="c.jid" :grupo="c.grupo" />
                        <div class="min-w-0 flex-1 border-b border-border/60 pb-2.5">
                            <div class="flex items-baseline justify-between gap-2">
                                <p class="truncate font-semibold text-ink">{{ c.nombre || 'Sin nombre' }}</p>
                                <span class="shrink-0 text-[11px]" :class="c.noLeidos ? 'font-semibold text-vino' : 'text-ink/50'">{{ horaLista(c.hora) }}</span>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <p class="truncate text-sm text-ink/60">
                                    <span v-if="c.ultimoDeMi" class="text-ink/45">Tú: </span>{{ c.ultimo || '' }}
                                </p>
                                <span v-if="c.noLeidos" class="flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-vino px-1.5 text-[11px] font-bold text-white">{{ c.noLeidos }}</span>
                            </div>
                            <!-- Derivación -->
                            <div v-if="c.asignacion" class="mt-1 flex items-center gap-1.5 text-[11px]">
                                <span v-if="c.asignacion.estado === 'resuelto'" class="flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 font-semibold text-emerald-700">
                                    <CheckCircle2 class="size-3" /> Resuelto
                                </span>
                                <span v-if="c.asignacion.asignadoA && veTodo" class="flex items-center gap-1 rounded-full bg-sky-50 px-2 py-0.5 font-semibold text-sky-700">
                                    <UserRoundCheck class="size-3" /> {{ c.asignacion.idAsignado === usuarioId ? 'Tú' : c.asignacion.asignadoA }}
                                </span>
                            </div>
                        </div>
                    </button>
                    <button
                        v-if="chatsFiltrados.length > limite"
                        type="button"
                        class="w-full py-3 text-sm font-semibold text-vino hover:bg-surface"
                        @click="limite += 100"
                    >Ver más chats ({{ chatsFiltrados.length - limite }})</button>
                </div>

                <!-- Lista de contactos -->
                <div v-else-if="tab === 'contactos'" class="flex-1 overflow-y-auto">
                    <p v-if="cargandoContactos && !contactos.length" class="p-6 text-center text-sm text-ink/50">Cargando contactos…</p>
                    <p v-else-if="!contactosFiltrados.length" class="p-6 text-center text-sm text-ink/50">
                        Sin resultados.
                        <button v-if="esNumero" type="button" class="mt-2 block w-full font-semibold text-vino hover:underline" @click="chatConNumero">
                            Escribir a +{{ busquedaNumero }}
                        </button>
                    </p>
                    <p v-else class="px-4 pb-1 text-xs font-semibold uppercase tracking-wide text-ink/40">{{ contactosFiltrados.length }} contactos</p>
                    <button
                        v-for="c in contactosFiltrados"
                        :key="c.jid"
                        type="button"
                        class="flex w-full items-center gap-3 px-3 py-2 text-left transition hover:bg-surface"
                        @click="abrirChat({ jid: c.jid, nombre: c.nombre || `+${c.numero}`, foto: c.foto, numero: c.numero })"
                    >
                        <Avatar :foto="c.foto" :nombre="c.nombre || c.numero" :clave="c.jid" tamano="size-10 text-sm" />
                        <div class="min-w-0">
                            <p class="truncate font-medium text-ink">{{ c.nombre || 'Sin nombre' }}</p>
                            <p v-if="c.numero" class="text-xs tabular-nums text-ink/55">+{{ c.numero }}</p>
                        </div>
                    </button>
                </div>

                <!-- Estados -->
                <div v-else class="flex-1 overflow-y-auto">
                    <div v-if="esAdmin" class="m-3 rounded-xl border border-border p-3">
                        <div class="flex items-center gap-3">
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-ink">Recibir estados</p>
                                <p class="text-xs text-ink/60">Guarda los estados que publiquen tus contactos.</p>
                            </div>
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="!!leerEstados"
                                :disabled="leerEstados === null || cambiandoAjuste"
                                class="relative h-6 w-11 shrink-0 rounded-full transition disabled:opacity-50"
                                :class="leerEstados ? 'bg-vino' : 'bg-ink/20'"
                                @click="alternarEstados"
                            >
                                <span class="absolute top-0.5 size-5 rounded-full bg-white shadow transition-all" :class="leerEstados ? 'left-[1.375rem]' : 'left-0.5'"></span>
                            </button>
                        </div>
                        <p v-if="leerEstados" class="mt-2 text-[11px] leading-snug text-ink/50">
                            Con esto activo, tus contactos verán que viste sus estados. Solo se guardan los estados publicados desde que lo activaste.
                        </p>
                    </div>

                    <p v-if="cargandoEstados" class="p-6 text-center text-sm text-ink/50">Cargando estados…</p>
                    <p v-else-if="!estados.length" class="px-6 py-8 text-center text-sm text-ink/50">
                        {{ leerEstados || !esAdmin ? 'No hay estados de las últimas 24 horas.' : 'Activa "Recibir estados" para ver los estados de tus contactos.' }}
                    </p>
                    <button
                        v-for="g in estados"
                        :key="g.jid"
                        type="button"
                        class="flex w-full items-center gap-3 px-3 py-2.5 text-left hover:bg-surface"
                        @click="visor = g"
                    >
                        <div class="rounded-full p-0.5 ring-2" :class="g.jid === 'yo' ? 'ring-ink/20' : 'ring-vino'">
                            <Avatar :foto="g.foto" :nombre="g.nombre" :clave="g.jid" tamano="size-11 text-sm" />
                        </div>
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-ink">{{ g.nombre }}</p>
                            <p class="text-xs text-ink/55">{{ g.items.length }} {{ g.items.length === 1 ? 'estado' : 'estados' }} · {{ horaLista(g.hora) }}</p>
                        </div>
                    </button>
                </div>
            </aside>

            <!-- ═════ Panel derecho: conversación ═════ -->
            <section v-if="activo" class="flex min-w-0 flex-1 flex-col">
                <!-- Encabezado del chat -->
                <div class="flex items-center gap-3 border-b border-border bg-card px-3 py-2.5">
                    <button type="button" class="rounded-full p-1.5 text-ink/60 hover:bg-surface md:hidden" title="Volver" @click="cerrarChat">
                        <ArrowLeft class="size-5" />
                    </button>
                    <Avatar :foto="activo.foto" :nombre="activo.nombre" :clave="activo.jid" :grupo="activo.grupo" tamano="size-10 text-sm" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold text-ink">{{ activo.nombre || 'Sin nombre' }}</p>
                        <p class="truncate text-xs text-ink/55">
                            {{ activo.grupo ? 'Grupo' : activo.numero ? `+${activo.numero}` : 'Contacto de WhatsApp' }}
                        </p>
                    </div>

                    <!-- Derivación -->
                    <span
                        v-if="activo.asignacion?.estado === 'resuelto'"
                        class="hidden items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 sm:flex"
                    ><CheckCircle2 class="size-3.5" /> Resuelto</span>
                    <span
                        v-else-if="activo.asignacion?.asignadoA"
                        class="hidden items-center gap-1 rounded-full bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-700 sm:flex"
                        :title="`Derivado a ${activo.asignacion.asignadoA}`"
                    ><UserRoundCheck class="size-3.5" /> {{ activo.asignacion.idAsignado === usuarioId ? 'Asignado a ti' : activo.asignacion.asignadoA }}</span>

                    <button
                        v-if="puede('chats.derivar') && equipo.length"
                        type="button"
                        class="flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-semibold text-ink/70 hover:bg-surface hover:text-vino"
                        title="Derivar a otra persona del equipo"
                        @click="abrirDerivar"
                    ><Forward class="size-4" /><span class="hidden lg:inline">Derivar</span></button>
                    <button
                        v-if="puede('chats.resolver') && activo.asignacion?.estado !== 'resuelto'"
                        type="button"
                        class="flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-semibold text-ink/70 hover:bg-emerald-50 hover:text-emerald-700"
                        title="Marcar como resuelto"
                        @click="resolver"
                    ><CheckCircle2 class="size-4" /><span class="hidden lg:inline">Resolver</span></button>
                    <button
                        v-if="puede('crm.ver') && !activo.grupo"
                        type="button"
                        class="flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-semibold text-ink/70 hover:bg-surface hover:text-vino"
                        title="Casos de este contacto en el CRM"
                        @click="panelCrm = true"
                    ><KanbanSquare class="size-4" /><span class="hidden lg:inline">CRM</span></button>
                    <button type="button" class="rounded-full p-2 text-ink/60 hover:bg-surface hover:text-ink" title="Actualizar" @click="cargarMensajes(1)">
                        <RefreshCw class="size-4" :class="{ 'animate-spin': cargandoMensajes }" />
                    </button>
                </div>

                <!-- Mensajes -->
                <div ref="zona" class="fondo-chat flex-1 overflow-y-auto py-3" @scroll="alDesplazar">
                    <p v-if="cargandoAnteriores" class="py-2 text-center text-xs text-ink/50">Cargando mensajes anteriores…</p>
                    <p v-else-if="pagina >= paginas && visibles.length" class="py-2 text-center text-xs text-ink/40">Inicio de la conversación</p>
                    <p v-if="cargandoMensajes && !visibles.length" class="py-10 text-center text-sm text-ink/50">Cargando mensajes…</p>
                    <p v-else-if="!visibles.length" class="py-10 text-center text-sm text-ink/50">No hay mensajes. ¡Escribe el primero!</p>

                    <template v-for="(m, i) in visibles" :key="m.id">
                        <div v-if="!mismoDia(m.hora, visibles[i - 1]?.hora)" class="my-3 flex justify-center">
                            <span class="rounded-full bg-card px-3 py-1 text-[11px] font-semibold capitalize text-ink/60 shadow-sm ring-1 ring-border">{{ etiquetaDia(m.hora) }}</span>
                        </div>
                        <!-- Nota interna o evento del equipo (el cliente no lo ve) -->
                        <div v-if="m.tipo === 'nota'" class="my-2 flex justify-center px-6">
                            <div
                                class="max-w-[85%] rounded-xl px-3 py-2 text-xs sm:max-w-[60%]"
                                :class="m.evento === 'nota'
                                    ? 'border border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100'
                                    : 'bg-card text-ink/70 ring-1 ring-border'"
                            >
                                <p class="flex items-center gap-1.5 font-semibold">
                                    <StickyNote v-if="m.evento === 'nota'" class="size-3.5" />
                                    <Forward v-else-if="m.evento === 'derivado'" class="size-3.5" />
                                    <CheckCircle2 v-else-if="m.evento === 'resuelto'" class="size-3.5" />
                                    <RotateCcw v-else class="size-3.5" />
                                    {{ m.autor }} · {{ m.evento === 'nota' ? 'Nota interna' : horaMensaje(m.hora) }}
                                </p>
                                <p class="mt-0.5 whitespace-pre-wrap break-words">{{ m.texto }}</p>
                            </div>
                        </div>
                        <Burbuja
                            v-else
                            :m="m"
                            :instancia="instancia"
                            :grupo="activo.grupo"
                            :mostrar-autor="activo.grupo && !m.deMi && (visibles[i - 1]?.participante !== m.participante || visibles[i - 1]?.deMi)"
                            :reacciones="reacciones[m.id] || []"
                            class="mb-1"
                            @responder="responder(m)"
                            @reaccionar="(e) => reaccionar(m, e)"
                            @guardar-sticker="guardarSticker(m)"
                            @ver-imagen="(url) => (imagenAmpliada = url)"
                            @abrir-chat="abrirChat"
                        />
                    </template>
                </div>

                <!-- Mensaje al cliente o nota interna para el equipo -->
                <div class="flex items-center gap-1 border-t border-border bg-card px-3 pt-2">
                    <button
                        v-if="puede('chats.responder')"
                        type="button"
                        class="rounded-full px-3 py-1 text-xs font-semibold transition"
                        :class="!modoNota ? 'bg-vino-subtle text-vino' : 'text-ink/60 hover:bg-surface'"
                        @click="modoNota = false"
                    >Mensaje</button>
                    <button
                        type="button"
                        class="flex items-center gap-1 rounded-full px-3 py-1 text-xs font-semibold transition"
                        :class="modoNota ? 'bg-amber-100 text-amber-800' : 'text-ink/60 hover:bg-surface'"
                        @click="modoNota = true"
                    ><StickyNote class="size-3.5" /> Nota interna</button>
                    <span v-if="!puede('chats.responder')" class="ml-auto text-[11px] text-ink/50">Tu área solo puede leer y dejar notas.</span>
                </div>

                <div v-if="modoNota" class="flex items-end gap-2 bg-card px-3 py-2">
                    <textarea
                        v-model="textoNota"
                        rows="2"
                        placeholder="Escribe una nota para el equipo (el cliente no la ve)"
                        class="max-h-36 flex-1 resize-none rounded-2xl border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-ink placeholder:text-ink/40 focus:border-amber-300 focus:ring-amber-200 dark:bg-amber-500/10"
                        @keydown.enter.exact.prevent="guardarNota"
                    ></textarea>
                    <button
                        type="button"
                        class="flex size-10 shrink-0 items-center justify-center rounded-full bg-amber-500 text-white hover:bg-amber-600 disabled:opacity-50"
                        :disabled="!textoNota.trim() || guardandoNota"
                        title="Guardar nota"
                        @click="guardarNota"
                    ><SendHorizontal class="size-5" /></button>
                </div>
                <Compositor
                    v-else
                    ref="compositor"
                    :instancia="instancia"
                    :jid="activo.jid"
                    :citado="citado"
                    :contactos="contactos"
                    @enviar="enviar"
                    @cancelar-cita="citado = null"
                    @error="avisar"
                />
            </section>

            <!-- Sin chat abierto -->
            <section v-else class="hidden flex-1 flex-col items-center justify-center gap-3 p-6 text-center md:flex">
                <div class="flex size-20 items-center justify-center rounded-full bg-vino-subtle text-vino"><MessageCircle class="size-10" /></div>
                <p class="font-display text-xl font-bold text-ink">{{ dispositivoActual?.nombre || 'WhatsApp' }}</p>
                <p class="max-w-sm text-sm text-ink/60">Elige un chat o un contacto para empezar. Los mensajes nuevos aparecen solos.</p>
            </section>
        </div>

        <!-- Imagen ampliada -->
        <div v-if="imagenAmpliada" class="fixed inset-0 z-50 flex items-center justify-center bg-black/90 p-4" @click="imagenAmpliada = null">
            <img :src="imagenAmpliada" alt="" class="max-h-full max-w-full rounded-lg object-contain" />
            <a :href="`${imagenAmpliada}?descargar=1`" class="absolute right-16 top-4 rounded-full p-2 text-white hover:bg-white/10" title="Descargar" @click.stop>
                <Download class="size-6" />
            </a>
            <button type="button" class="absolute right-4 top-4 rounded-full p-2 text-white hover:bg-white/10" title="Cerrar"><X class="size-6" /></button>
        </div>

        <!-- Visor de estados -->
        <VisorEstados v-if="visor" :grupo="visor" :instancia="instancia" @cerrar="visor = null" @terminado="siguienteEstado" />

        <!-- Derivar chat -->
        <Modal :show="derivando" max-width="md" @close="derivando = false">
            <form class="space-y-4 p-6" @submit.prevent="derivar">
                <div>
                    <h3 class="text-lg text-ink font-medium">Derivar chat</h3>
                    <p class="text-sm text-ink/60">{{ activo?.nombre }} · la persona elegida lo verá en su lista y podrá atenderlo.</p>
                </div>
                <div class="max-h-72 space-y-1.5 overflow-y-auto">
                    <label
                        v-for="p in equipo"
                        :key="p.id"
                        class="flex cursor-pointer items-center gap-3 rounded-xl border border-border p-3 hover:bg-surface"
                        :class="{ 'border-vino/40 bg-vino-subtle/50': derivarA === p.id }"
                    >
                        <input v-model="derivarA" type="radio" :value="p.id" class="border-border text-vino focus:ring-vino/30" />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-semibold text-ink">{{ p.nombre }}{{ p.id === usuarioId ? ' (tú)' : '' }}</span>
                            <span class="block text-xs text-ink/60">{{ p.area || 'Sin área' }}{{ p.pendiente ? ' · aún no activa su cuenta' : '' }}</span>
                        </span>
                    </label>
                    <label v-if="esAdmin && activo?.asignacion?.idAsignado" class="flex cursor-pointer items-center gap-3 rounded-xl border border-dashed border-border p-3 text-sm text-ink/70 hover:bg-surface">
                        <input v-model="derivarA" type="radio" value="" class="border-border text-vino focus:ring-vino/30" />
                        Quitar la derivación (sin asignar)
                    </label>
                </div>
                <div>
                    <label class="text-sm font-medium text-ink" for="nota-derivar">Nota para el equipo (opcional)</label>
                    <textarea
                        id="nota-derivar"
                        v-model="notaDerivar"
                        rows="2"
                        maxlength="500"
                        placeholder="Ej: quiere cotizar 20 unidades, ya le envié el catálogo"
                        class="mt-1 block w-full resize-none rounded-xl border-border bg-surface text-sm text-ink focus:border-vino focus:ring-vino/30"
                    ></textarea>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" class="rounded-xl px-4 py-2 text-sm font-semibold text-ink/70 hover:bg-surface" @click="derivando = false">Cancelar</button>
                    <button
                        type="submit"
                        class="rounded-full bg-vino px-4 py-2 text-sm font-semibold text-white hover:bg-vino-hover disabled:opacity-50"
                        :disabled="enviandoDerivar || (derivarA === '' && !activo?.asignacion?.idAsignado) || derivarA === (activo?.asignacion?.idAsignado || '')"
                    >{{ enviandoDerivar ? 'Derivando…' : 'Derivar' }}</button>
                </div>
            </form>
        </Modal>

        <PanelCrm v-if="instancia && puede('crm.ver')" v-model:abierto="panelCrm" :instancia="instancia" :chat="activo" />

        <!-- Aviso -->
        <Transition enter-from-class="opacity-0 translate-y-2" leave-to-class="opacity-0" enter-active-class="transition" leave-active-class="transition">
            <div v-if="aviso" class="fixed bottom-6 left-1/2 z-50 -translate-x-1/2 rounded-xl bg-cacao px-4 py-2.5 text-sm text-white shadow-navy">{{ aviso }}</div>
        </Transition>
    </AuthenticatedLayout>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import {
    AlertTriangle, ArrowLeft, CheckCircle2, CircleDashed, Contact, Download, Forward, MessageCircle, MessagesSquare, RefreshCw, RotateCcw,
    Search, SendHorizontal, StickyNote, UserRoundCheck, X, KanbanSquare,
} from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Avatar from './Chat/Avatar.vue';
import Burbuja from './Chat/Burbuja.vue';
import Compositor from './Chat/Compositor.vue';
import VisorEstados from './Chat/VisorEstados.vue';
import PanelCrm from './Chat/PanelCrm.vue';
import { etiquetaDia, horaLista, horaMensaje, mismoDia, normalizar, vistaPrevia } from './Chat/util';
import Modal from '@/Components/Modal.vue';

const props = defineProps({
    dispositivos: { type: Array, default: () => [] },
    instancia: { type: String, default: null },
    seq: { type: Number, default: 0 },
    leerEstados: { type: Boolean, default: null },
    apiOnline: { type: Boolean, default: true },
    // Equipo: personas a las que se puede derivar un chat de este número, y lo que puede hacer el usuario.
    equipo: { type: Array, default: () => [] },
    permisos: { type: Array, default: () => [] },
    esAdmin: { type: Boolean, default: false },
    usuarioId: { type: Number, default: null },
    abrir: { type: String, default: null }, // jid a abrir al entrar (desde el CRM)
});

const POLL_MS = 3000;
const silencioso = { silent: true }; // no muestra el indicador global de carga

const dispositivoActual = computed(() => props.dispositivos.find((d) => d.instancia === props.instancia));

const puede = (permiso) => props.esAdmin || props.permisos.includes(permiso);
const veTodo = computed(() => puede('chats.todos'));

const pestanas = [
    { id: 'chats', texto: 'Chats', icono: MessagesSquare },
    puede('contactos.ver') && { id: 'contactos', texto: 'Contactos', icono: Contact },
    puede('estados.ver') && { id: 'estados', texto: 'Estados', icono: CircleDashed },
].filter(Boolean);

// Quien ve todos los chats puede filtrar por derivación; quien solo ve los suyos, por abiertos/resueltos.
const filtros = computed(() => (veTodo.value
    ? [['todos', 'Todos'], ['noLeidos', 'No leídos'], ['sinAsignar', 'Sin asignar'], ['mios', 'Míos'], ['grupos', 'Grupos']]
    : [['todos', 'Todos'], ['noLeidos', 'No leídos'], ['abiertos', 'Abiertos'], ['resueltos', 'Resueltos']]));

const tab = ref('chats');
const busqueda = ref('');
const filtro = ref('todos');
const limite = ref(150);

const chats = ref([]);
const contactos = ref([]);
const estados = ref([]);
const cargandoChats = ref(false);
const cargandoContactos = ref(false);
const cargandoEstados = ref(false);
const leerEstados = ref(props.leerEstados);
const cambiandoAjuste = ref(false);

const activo = ref(null);
const mensajes = ref([]);
const pagina = ref(1);
const paginas = ref(1);
const cargandoMensajes = ref(false);
const cargandoAnteriores = ref(false);
const citado = ref(null);
const zona = ref(null);
const compositor = ref(null);

const visor = ref(null);
const imagenAmpliada = ref(null);
const aviso = ref('');

// Equipo
const notas = ref([]);
const modoNota = ref(!puede('chats.responder'));
const textoNota = ref('');
const guardandoNota = ref(false);
const derivando = ref(false);
const derivarA = ref('');
const notaDerivar = ref('');
const panelCrm = ref(false);
const enviandoDerivar = ref(false);

let seq = props.seq;
let poll = null;

// ═════ Listas ═════

const busquedaNorm = computed(() => normalizar(busqueda.value.trim()));
const busquedaNumero = computed(() => busqueda.value.replace(/\D/g, ''));
const esNumero = computed(() => busquedaNumero.value.length >= 9 && /^[+\d\s\-()]+$/.test(busqueda.value.trim()));

const chatsFiltrados = computed(() => {
    const q = busquedaNorm.value;
    return chats.value.filter((c) => {
        if (filtro.value === 'noLeidos' && !c.noLeidos) return false;
        if (filtro.value === 'grupos' && !c.grupo) return false;
        if (filtro.value === 'sinAsignar' && c.asignacion?.idAsignado) return false;
        if (filtro.value === 'mios' && c.asignacion?.idAsignado !== props.usuarioId) return false;
        if (filtro.value === 'abiertos' && c.asignacion?.estado === 'resuelto') return false;
        if (filtro.value === 'resueltos' && c.asignacion?.estado !== 'resuelto') return false;
        if (!q) return true;
        return normalizar(c.nombre).includes(q) || (c.numero || '').includes(q) || normalizar(c.ultimo).includes(q);
    });
});
const chatsVisibles = computed(() => chatsFiltrados.value.slice(0, limite.value));

const contactosFiltrados = computed(() => {
    const q = busquedaNorm.value;
    return q ? contactos.value.filter((c) => normalizar(c.nombre).includes(q) || (c.numero || '').includes(q)) : contactos.value;
});

const chatsNoLeidos = computed(() => chats.value.filter((c) => c.noLeidos).length);
const noLeidosTotal = computed(() => chats.value.reduce((t, c) => t + (c.noLeidos || 0), 0));

watch(busqueda, () => { limite.value = 150; });

const cargarChats = async () => {
    cargandoChats.value = true;
    try {
        const { data } = await axios.get(route('chat.chats', props.instancia), silencioso);
        chats.value = data.chats;
    } catch {
        avisar('No se pudieron cargar los chats.');
    } finally {
        cargandoChats.value = false;
    }
};

const cargarContactos = async () => {
    cargandoContactos.value = true;
    try {
        const { data } = await axios.get(route('chat.contactos', props.instancia), silencioso);
        contactos.value = data.contactos;
    } catch {
        avisar('No se pudieron cargar los contactos.');
    } finally {
        cargandoContactos.value = false;
    }
};

const cargarEstados = async () => {
    cargandoEstados.value = true;
    try {
        const { data } = await axios.get(route('chat.estados', props.instancia), silencioso);
        estados.value = data.estados;
    } catch {
        avisar('No se pudieron cargar los estados.');
    } finally {
        cargandoEstados.value = false;
    }
};

const cambiarTab = (t) => {
    tab.value = t;
    busqueda.value = '';
    if (t === 'estados') cargarEstados();
};

const cambiarInstancia = (instancia) => router.get(route('chat'), { instancia });

const alternarEstados = async () => {
    cambiandoAjuste.value = true;
    try {
        const { data } = await axios.post(route('chat.estados.leer', props.instancia), { activo: !leerEstados.value }, silencioso);
        leerEstados.value = data.leerEstados;
        avisar(data.leerEstados ? 'Listo: se guardarán los estados nuevos de tus contactos.' : 'Ya no se guardarán estados nuevos.');
    } catch (e) {
        avisar(e.response?.data?.message || 'No se pudo cambiar el ajuste.');
    } finally {
        cambiandoAjuste.value = false;
    }
};

const siguienteEstado = () => {
    const i = estados.value.indexOf(visor.value);
    visor.value = estados.value[i + 1] || null;
};

// ═════ Conversación ═════

// Las reacciones no se muestran como mensajes: se agrupan bajo el mensaje al que reaccionan.
// Las notas internas y eventos del equipo se intercalan por hora (solo las del tramo ya cargado).
const visibles = computed(() => {
    const lista = mensajes.value.filter((m) => m.tipo !== 'reaccion');
    if (!notas.value.length) return lista;
    const desde = pagina.value >= paginas.value || !lista.length ? 0 : (lista[0].hora || 0);
    return [...lista, ...notas.value.filter((n) => n.hora >= desde)]
        .map((m, i) => [m, i])
        .sort((a, b) => (a[0].hora || 0) - (b[0].hora || 0) || a[1] - b[1])
        .map(([m]) => m);
});

const reacciones = computed(() => {
    const porMensaje = {};
    for (const m of mensajes.value) {
        if (m.tipo !== 'reaccion' || !m.extra?.mensajeId) continue;
        const quien = m.deMi ? 'yo' : (m.participante || m.jid);
        porMensaje[m.extra.mensajeId] ??= {};
        if (m.extra.emoji) porMensaje[m.extra.mensajeId][quien] = { emoji: m.extra.emoji, deMi: m.deMi };
        else delete porMensaje[m.extra.mensajeId][quien];
    }
    return Object.fromEntries(Object.entries(porMensaje).map(([id, r]) => [id, Object.values(r)]));
});

const abrirChat = (chat) => {
    const existente = chats.value.find((c) => c.jid === chat.jid);
    activo.value = existente || {
        jid: chat.jid,
        nombre: chat.nombre,
        foto: chat.foto || null,
        numero: chat.numero || (chat.jid.endsWith('@s.whatsapp.net') ? chat.jid.split('@')[0] : null),
        grupo: chat.jid.endsWith('@g.us'),
        noLeidos: 0,
        asignacion: null,
    };
    citado.value = null;
    mensajes.value = [];
    notas.value = [];
    textoNota.value = '';
    cargarMensajes(1);
};

const cerrarChat = () => { activo.value = null; };

const chatConNumero = () => {
    const numero = busquedaNumero.value;
    abrirChat({ jid: `${numero}@s.whatsapp.net`, nombre: `+${numero}`, numero });
    busqueda.value = '';
};

const cargarMensajes = async (p) => {
    if (!activo.value) return;
    const jid = activo.value.jid;
    p === 1 ? (cargandoMensajes.value = true) : (cargandoAnteriores.value = true);

    try {
        const { data } = await axios.get(route('chat.mensajes', props.instancia), { params: { jid, pagina: p }, ...silencioso });
        if (activo.value?.jid !== jid) return; // se cambió de chat mientras cargaba

        pagina.value = data.pagina;
        paginas.value = Math.max(data.paginas, 1);

        if (p === 1) {
            // Conserva los mensajes recién enviados que aún no están en la API.
            const pendientes = mensajes.value.filter((m) => m.estado === 'pendiente');
            mensajes.value = [...data.mensajes, ...pendientes];
            notas.value = data.notas || [];
            fijarAsignacion(jid, data.asignacion || null);
            await nextTick();
            bajar();
            marcarLeidos(data.mensajes);
        } else {
            const el = zona.value;
            const alto = el.scrollHeight;
            const ids = new Set(mensajes.value.map((m) => m.id));
            mensajes.value = [...data.mensajes.filter((m) => !ids.has(m.id)), ...mensajes.value];
            await nextTick();
            el.scrollTop = el.scrollHeight - alto; // mantiene la posición al agregar arriba
        }
    } catch {
        avisar('No se pudieron cargar los mensajes.');
    } finally {
        cargandoMensajes.value = false;
        cargandoAnteriores.value = false;
    }
};

const alDesplazar = () => {
    const el = zona.value;
    if (el && el.scrollTop < 120 && pagina.value < paginas.value && !cargandoAnteriores.value && !cargandoMensajes.value) {
        cargarMensajes(pagina.value + 1);
    }
};

const cercaDelFinal = () => {
    const el = zona.value;
    return !el || el.scrollHeight - el.scrollTop - el.clientHeight < 200;
};

const bajar = () => {
    const el = zona.value;
    if (el) el.scrollTop = el.scrollHeight;
};

const marcarLeidos = (lista) => {
    const chat = activo.value;
    if (!chat) return;
    const ids = lista.filter((m) => !m.deMi && m.tipo !== 'reaccion').slice(-20).map((m) => m.id);
    const enLista = chats.value.find((c) => c.jid === chat.jid);
    if (enLista) enLista.noLeidos = 0;
    if (ids.length && !document.hidden) {
        axios.post(route('chat.leer', props.instancia), { jid: chat.jid, ids }, silencioso).catch(() => {});
    }
};

// Actualiza (o crea) el chat en la lista con su último mensaje y lo sube arriba.
const actualizarChat = (m) => {
    let c = chats.value.find((x) => x.jid === m.jid);
    if (!c) {
        const numero = m.jid.endsWith('@s.whatsapp.net') ? m.jid.split('@')[0] : null;
        c = {
            jid: m.jid,
            nombre: activo.value?.jid === m.jid ? activo.value.nombre : (!m.deMi && !m.jid.endsWith('@g.us') && m.autor) || (numero ? `+${numero}` : 'Nuevo chat'),
            numero, foto: null, grupo: m.jid.endsWith('@g.us'), noLeidos: 0,
        };
    } else {
        chats.value = chats.value.filter((x) => x !== c);
    }
    c.ultimo = vistaPrevia(m);
    c.ultimoDeMi = m.deMi;
    c.hora = m.hora || Math.floor(Date.now() / 1000);
    const abierto = activo.value?.jid === m.jid && !document.hidden;
    if (!m.deMi && !abierto && m.tipo !== 'reaccion') c.noLeidos = (c.noLeidos || 0) + 1;
    chats.value.unshift(c);
};

// ═════ Envío ═════

let tempId = 0;

const enviar = async (datos, vista) => {
    const chat = activo.value;
    if (!chat) return;

    const temp = {
        id: `tmp-${++tempId}`, jid: chat.jid, deMi: true, hora: Math.floor(Date.now() / 1000), estado: 'pendiente',
        tipo: 'texto', texto: null, media: false, mime: null, archivo: null, extra: null,
        citado: citado.value?.vista || null, ...vista,
    };
    mensajes.value.push(temp);
    actualizarChat(temp);
    await nextTick();
    bajar();

    const form = new FormData();
    form.append('jid', chat.jid);
    for (const [k, v] of Object.entries(datos)) {
        if (Array.isArray(v)) v.forEach((x) => form.append(`${k}[]`, x));
        else if (v !== undefined && v !== null) form.append(k, v);
    }
    if (citado.value) form.append('citado', citado.value.id);
    citado.value = null;

    try {
        const { data } = await axios.post(route('chat.enviar', props.instancia), form, silencioso);
        const i = mensajes.value.findIndex((m) => m.id === temp.id);
        if (i === -1) return;
        // Si el webhook ya lo agregó, se quita el provisional; si no, se reemplaza.
        if (data.mensaje && mensajes.value.some((m) => m.id === data.mensaje.id)) mensajes.value.splice(i, 1);
        else if (data.mensaje) mensajes.value[i] = { ...data.mensaje, urlLocal: temp.urlLocal, citado: data.mensaje.citado || temp.citado };
        else mensajes.value[i] = { ...temp, estado: 'enviado' };
    } catch (e) {
        temp.estado = 'error';
        const i = mensajes.value.findIndex((m) => m.id === temp.id);
        if (i !== -1) mensajes.value[i] = { ...temp };
        avisar(e.response?.data?.message || 'No se pudo enviar el mensaje.');
    }
};

const responder = (m) => {
    citado.value = { id: m.id, deMi: m.deMi, autor: m.autor || activo.value?.nombre, vista: vistaPrevia(m) };
};

const reaccionar = async (m, emoji) => {
    // Tocar la misma reacción la quita.
    const actual = (reacciones.value[m.id] || []).find((r) => r.deMi)?.emoji;
    const nuevo = actual === emoji ? '' : emoji;
    const temp = {
        id: `tmp-${++tempId}`, jid: m.jid, deMi: true, hora: Math.floor(Date.now() / 1000),
        tipo: 'reaccion', extra: { emoji: nuevo, mensajeId: m.id },
    };
    mensajes.value.push(temp);
    try {
        await axios.post(route('chat.reaccionar', props.instancia), { jid: m.jid, id: m.id, deMi: m.deMi, emoji: nuevo }, silencioso);
    } catch (e) {
        mensajes.value = mensajes.value.filter((x) => x !== temp);
        avisar(e.response?.data?.message || 'No se pudo reaccionar.');
    }
};

const guardarSticker = async (m) => {
    try {
        await axios.post(route('chat.stickers.guardar', props.instancia), { mensaje: m.id }, silencioso);
        avisar('Sticker guardado en "Mis stickers".');
    } catch {
        avisar('No se pudo guardar el sticker.');
    }
};

// ═════ Equipo: derivar, resolver y notas internas ═════

// Actualiza la derivación del chat en la lista y en el encabezado.
const fijarAsignacion = (jid, asignacion) => {
    const c = chats.value.find((x) => x.jid === jid);
    if (c) c.asignacion = asignacion;
    if (activo.value?.jid === jid) activo.value.asignacion = asignacion;
};

const agregarNota = (jid, nota) => {
    if (!nota || activo.value?.jid !== jid || notas.value.some((n) => n.id === nota.id)) return;
    const bajarDespues = cercaDelFinal();
    notas.value.push(nota);
    if (bajarDespues) nextTick(bajar);
};

const abrirDerivar = () => {
    derivarA.value = activo.value?.asignacion?.idAsignado || '';
    notaDerivar.value = '';
    derivando.value = true;
};

const derivar = async () => {
    const chat = activo.value;
    if (!chat) return;
    enviandoDerivar.value = true;
    try {
        const { data } = await axios.post(route('chat.derivar', props.instancia), {
            jid: chat.jid, id_usuario: derivarA.value || null, nota: notaDerivar.value || null,
        }, silencioso);
        fijarAsignacion(chat.jid, data.asignacion);
        derivando.value = false;
        avisar(data.asignacion?.asignadoA ? `Chat derivado a ${data.asignacion.asignadoA}.` : 'Se quitó la derivación.');
        // Si deja de ser suyo y no ve todos los chats, el chat desaparece de su lista.
        if (!veTodo.value && data.asignacion?.idAsignado !== props.usuarioId) quitarChat(chat.jid);
    } catch (e) {
        avisar(e.response?.data?.message || 'No se pudo derivar el chat.');
    } finally {
        enviandoDerivar.value = false;
    }
};

const resolver = async () => {
    const chat = activo.value;
    if (!chat) return;
    try {
        const { data } = await axios.post(route('chat.resolver', props.instancia), { jid: chat.jid }, silencioso);
        fijarAsignacion(chat.jid, data.asignacion);
        avisar('Chat marcado como resuelto.');
    } catch (e) {
        avisar(e.response?.data?.message || 'No se pudo resolver el chat.');
    }
};

const guardarNota = async () => {
    const chat = activo.value;
    const texto = textoNota.value.trim();
    if (!chat || !texto || guardandoNota.value) return;
    guardandoNota.value = true;
    try {
        const { data } = await axios.post(route('chat.notas', props.instancia), { jid: chat.jid, texto }, silencioso);
        textoNota.value = '';
        agregarNota(chat.jid, data.nota);
        nextTick(bajar);
    } catch (e) {
        avisar(e.response?.data?.message || 'No se pudo guardar la nota.');
    } finally {
        guardandoNota.value = false;
    }
};

const quitarChat = (jid) => {
    chats.value = chats.value.filter((c) => c.jid !== jid);
    if (activo.value?.jid === jid) activo.value = null;
};

// ═════ Tiempo real ═════

const RANGO = { pendiente: 0, error: 0, enviado: 1, entregado: 2, leido: 3 };

const procesar = (ev) => {
    if (ev.tipo === 'nota') {
        agregarNota(ev.jid, ev.nota);
        return;
    }

    if (ev.tipo === 'asignacion') {
        const mio = ev.asignacion?.idAsignado === props.usuarioId;
        if (!veTodo.value && !mio) {
            // Se lo derivaron a otra persona: deja de verlo.
            if (activo.value?.jid === ev.jid) avisar(`El chat se derivó a ${ev.asignacion?.asignadoA || 'otra persona'}.`);
            quitarChat(ev.jid);
            return;
        }
        if (!chats.value.some((c) => c.jid === ev.jid)) {
            // Le derivaron un chat nuevo: se recarga la lista para traerlo con nombre y foto.
            cargarChats();
            if (mio && ev.nota?.autor) avisar(`${ev.nota.autor} te derivó un chat.`);
        }
        fijarAsignacion(ev.jid, ev.asignacion);
        agregarNota(ev.jid, ev.nota);
        return;
    }

    if (ev.tipo === 'estado') {
        const m = mensajes.value.find((x) => x.id === ev.id);
        if (m && (RANGO[ev.estado] ?? 0) > (RANGO[m.estado] ?? 0)) m.estado = ev.estado;
        return;
    }

    const m = ev.mensaje;
    if (!m?.jid) return;

    if (m.jid === 'status@broadcast') {
        if (tab.value === 'estados' && !visor.value) cargarEstados();
        return;
    }

    if (activo.value?.jid === m.jid) {
        const existente = mensajes.value.findIndex((x) => x.id === m.id);
        if (existente !== -1) {
            mensajes.value[existente] = { ...mensajes.value[existente], ...m, urlLocal: mensajes.value[existente].urlLocal };
            return;
        }
        // Un mensaje propio enviado desde esta pantalla puede llegar antes que la respuesta del POST.
        if (m.deMi) {
            const prov = mensajes.value.findIndex((x) => x.estado === 'pendiente' && x.tipo === m.tipo && (x.tipo !== 'texto' || x.texto?.trim() === m.texto?.trim()));
            if (prov !== -1) {
                mensajes.value[prov] = { ...m, urlLocal: mensajes.value[prov].urlLocal, citado: m.citado || mensajes.value[prov].citado };
                return;
            }
        }
        const bajarDespues = m.deMi || cercaDelFinal();
        mensajes.value.push(m);
        if (!m.deMi) marcarLeidos([m]);
        if (bajarDespues) nextTick(bajar);
    }

    actualizarChat(m);
};

const consultarNovedades = async () => {
    if (document.hidden && Math.random() < 0.6) return; // en segundo plano se consulta menos
    try {
        const { data } = await axios.get(route('chat.novedades', props.instancia), { params: { desde: seq }, ...silencioso });
        if (data.reiniciar) {
            seq = data.seq;
            cargarChats();
            if (activo.value) cargarMensajes(1);
            return;
        }
        data.eventos.forEach(procesar);
        seq = data.seq;
    } catch {
        // Se reintenta en la siguiente vuelta.
    }
};

// Al volver a la pestaña se marcan como leídos los mensajes del chat abierto.
const alCambiarVisibilidad = () => {
    if (!document.hidden && activo.value) marcarLeidos(mensajes.value);
};

let temporizadorAviso = null;
const avisar = (texto) => {
    aviso.value = texto;
    clearTimeout(temporizadorAviso);
    temporizadorAviso = setTimeout(() => { aviso.value = ''; }, 4000);
};

onMounted(() => {
    if (!props.instancia) return;
    cargarChats().then(() => {
        if (props.abrir && !activo.value) {
            const c = chats.value.find((x) => x.jid === props.abrir);
            abrirChat(c || { jid: props.abrir, nombre: props.abrir.endsWith('@s.whatsapp.net') ? `+${props.abrir.split('@')[0]}` : 'Contacto' });
        }
    });
    if (puede('contactos.ver')) cargarContactos();
    poll = setInterval(consultarNovedades, POLL_MS);
    document.addEventListener('visibilitychange', alCambiarVisibilidad);
});

onBeforeUnmount(() => {
    clearInterval(poll);
    document.removeEventListener('visibilitychange', alCambiarVisibilidad);
});
</script>

<style scoped>
.fondo-chat {
    background-image: radial-gradient(circle at 1px 1px, rgb(var(--ink) / 0.05) 1px, transparent 0);
    background-size: 22px 22px;
}
</style>
