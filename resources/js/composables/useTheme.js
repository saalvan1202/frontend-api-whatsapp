import { useDark, useToggle } from '@vueuse/core';

// Clave compartida con el script inline de resources/views/app.blade.php (evita el parpadeo al cargar).
export const THEME_STORAGE_KEY = 'prime-theme';

// Pone o quita la clase `dark` en <html>. Guarda 'dark' / 'light' en localStorage;
// si el usuario nunca eligió, sigue la preferencia del sistema operativo.
export const isDark = useDark({ storageKey: THEME_STORAGE_KEY });
export const toggleTheme = useToggle(isDark);
