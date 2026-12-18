// Utilidades del módulo de chat.

export const EMOJIS_REACCION = ['👍', '❤️', '😂', '😮', '😢', '🙏'];

export const EMOJIS = [
    '😀', '😃', '😄', '😁', '😆', '😅', '🤣', '😂', '🙂', '😉', '😊', '😇', '🥰', '😍', '🤩', '😘',
    '😋', '😛', '😜', '🤪', '🤗', '🤭', '🤫', '🤔', '🤐', '😐', '😑', '😶', '😏', '😒', '🙄', '😬',
    '😌', '😔', '😪', '😴', '😷', '🤒', '🥵', '🥶', '😎', '🤓', '😕', '😟', '😮', '😲', '😳', '🥺',
    '😢', '😭', '😱', '😖', '😣', '😞', '😩', '😫', '😤', '😡', '🤬', '👍', '👎', '👌', '✌️', '🤞',
    '🤝', '🙏', '👏', '🙌', '💪', '👋', '❤️', '🧡', '💛', '💚', '💙', '💜', '🖤', '💔', '💯', '🔥',
    '✨', '🎉', '🎂', '🎁', '✅', '❌', '⚠️', '📌', '📍', '📞', '💬', '⏰', '☕', '🍕', '⚽', '🚀',
];

// Hora corta para la lista de chats: "14:05", "Ayer", "lun", "12/11/26".
export function horaLista(segundos) {
    if (!segundos) return '';
    const fecha = new Date(segundos * 1000);
    const hoy = new Date();
    const dias = Math.floor((inicioDia(hoy) - inicioDia(fecha)) / 86400000);

    if (dias <= 0) return fecha.toLocaleTimeString('es-PE', { hour: '2-digit', minute: '2-digit' });
    if (dias === 1) return 'Ayer';
    if (dias < 7) return fecha.toLocaleDateString('es-PE', { weekday: 'short' });
    return fecha.toLocaleDateString('es-PE', { day: '2-digit', month: '2-digit', year: '2-digit' });
}

export function horaMensaje(segundos) {
    if (!segundos) return '';
    return new Date(segundos * 1000).toLocaleTimeString('es-PE', { hour: '2-digit', minute: '2-digit' });
}

// Separador de día en la conversación: "Hoy", "Ayer", "martes, 8 de diciembre".
export function etiquetaDia(segundos) {
    const fecha = new Date(segundos * 1000);
    const dias = Math.floor((inicioDia(new Date()) - inicioDia(fecha)) / 86400000);
    if (dias <= 0) return 'Hoy';
    if (dias === 1) return 'Ayer';
    return fecha.toLocaleDateString('es-PE', { weekday: 'long', day: 'numeric', month: 'long', year: dias > 300 ? 'numeric' : undefined });
}

export function mismoDia(a, b) {
    return a && b && inicioDia(new Date(a * 1000)) === inicioDia(new Date(b * 1000));
}

function inicioDia(fecha) {
    return new Date(fecha.getFullYear(), fecha.getMonth(), fecha.getDate()).getTime();
}

export function iniciales(nombre) {
    const limpio = (nombre || '').replace(/[^\p{L}\p{N}\s]/gu, '').trim();
    if (!limpio) return '#';
    const partes = limpio.split(/\s+/);
    return ((partes[0]?.[0] || '') + (partes[1]?.[0] || '')).toUpperCase();
}

// Color estable para el avatar de cada chat.
const COLORES = ['bg-rose-500', 'bg-amber-500', 'bg-emerald-500', 'bg-sky-500', 'bg-violet-500', 'bg-teal-500', 'bg-orange-500', 'bg-fuchsia-500'];
export function colorAvatar(clave) {
    let h = 0;
    for (const c of clave || '') h = (h * 31 + c.charCodeAt(0)) >>> 0;
    return COLORES[h % COLORES.length];
}

// Texto corto para la lista de chats (igual que ChatMensaje::vistaPrevia en PHP).
export function vistaPrevia(m) {
    if (!m) return '';
    switch (m.tipo) {
        case 'texto': return m.texto || '';
        case 'imagen': return '📷 ' + (m.texto || 'Foto');
        case 'video': return '🎥 ' + (m.texto || 'Video');
        case 'audio': return '🎤 Audio';
        case 'documento': return '📄 ' + (m.archivo || 'Documento');
        case 'sticker': return '💟 Sticker';
        case 'ubicacion': return '📍 Ubicación';
        case 'contacto': return '👤 ' + (m.extra?.nombre || 'Contacto');
        case 'encuesta': return '📊 ' + (m.extra?.pregunta || 'Encuesta');
        case 'reaccion': return 'Reaccionó ' + (m.extra?.emoji || '');
        default: return m.texto || 'Mensaje';
    }
}

export function tamanoArchivo(bytes) {
    if (!bytes) return '';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1048576) return `${(bytes / 1024).toFixed(0)} KB`;
    return `${(bytes / 1048576).toFixed(1)} MB`;
}

// Quita tildes para buscar sin importar acentos.
export function normalizar(texto) {
    return (texto || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
}

// Formato básico de WhatsApp (*negrita*, _cursiva_, ~tachado~, ```mono```) y enlaces, con el HTML escapado.
export function formatoWhatsapp(texto) {
    const escapado = (texto || '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

    return escapado
        .replace(/```([\s\S]+?)```/g, '<code class="font-mono text-[0.85em]">$1</code>')
        .replace(/(^|[\s(])\*([^*\n]+)\*(?=[\s).,!?:;]|$)/g, '$1<strong>$2</strong>')
        .replace(/(^|[\s(])_([^_\n]+)_(?=[\s).,!?:;]|$)/g, '$1<em>$2</em>')
        .replace(/(^|[\s(])~([^~\n]+)~(?=[\s).,!?:;]|$)/g, '$1<s>$2</s>')
        .replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener noreferrer" class="underline break-all">$1</a>');
}
