import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: ['class'],
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
        './resources/js/**/*.js',
    ],

    theme: {
    	extend: {
    		fontFamily: {
    			// Identidad Hilead: Poppins en todo (ver Documentacion/identidad-visual.html)
    			sans: ['Poppins', ...defaultTheme.fontFamily.sans],
    			display: ['Poppins', ...defaultTheme.fontFamily.sans]
    		},
    		// Poppins pesa más que otras fuentes: la negrita se aligera para que la app respire como la referencia.
    		fontWeight: {
    			bold: '600',
    			extrabold: '600',
    			black: '700'
    		},
    		borderRadius: {
    			lg: 'var(--radius)',
    			md: 'calc(var(--radius) - 2px)',
    			sm: 'calc(var(--radius) - 4px)',
    			'brand-md': '10px',
    			'brand-lg': '16px'
    		},
    		boxShadow: {
    			'cta': '0 8px 20px rgba(14, 79, 71, 0.22)',
    			'cta-hover': '0 12px 28px rgba(14, 79, 71, 0.30)',
    			'navy': '0 10px 30px rgba(11, 46, 43, 0.15)',
    			'soft': '0 1px 2px rgba(11, 46, 43, 0.04), 0 8px 24px rgba(11, 46, 43, 0.06)',
    		},
    		colors: {
    			// Identidad Hilead. Los nombres (vino, cacao, crema, celeste) se conservan para no tocar
    			// cada página, pero sus valores ya son la paleta verde: vino = Pino, cacao = Abismo,
    			// crema = Niebla verde, celeste = Brote.
    			pino: { DEFAULT: '#0E4F47', claro: '#2E8B7E' },
    			abismo: '#0B2E2B',
    			salvia: '#7F9870',
    			brote: '#8DBE6E',
    			viva: '#4FA640',
    			cacao: { DEFAULT: '#0B2E2B', soft: '#123A36' },
    			// Tokens que cambian con el tema (ver --ink / --surface en app.css)
    			ink: 'rgb(var(--ink) / <alpha-value>)',
    			surface: { DEFAULT: 'rgb(var(--surface) / <alpha-value>)', 2: 'rgb(var(--surface-2) / <alpha-value>)' },
    			// vino = color de marca y cambia con el tema: Pino en claro, Brote en oscuro (--vino en app.css)
    			vino: { DEFAULT: 'rgb(var(--vino) / <alpha-value>)', fg: 'rgb(var(--vino-fg) / <alpha-value>)', hover: 'rgb(var(--vino-hover) / <alpha-value>)', claro: '#2E8B7E', chart: '#008C7A', subtle: 'rgb(var(--vino) / 0.1)' },
    			celeste: { DEFAULT: '#8DBE6E', hover: '#7DB05C', chart: '#7DB346', subtle: 'rgba(141, 190, 110, 0.2)' },
    			crema: { DEFAULT: '#E6EFEE', light: '#F2F7F8' },
    			// Alias heredados: prime-red = Pino, prime-navy = Abismo
    			'prime-red': {
    				DEFAULT: '#0E4F47',
    				hover: '#0A3D37',
    				subtle: 'rgba(14, 79, 71, 0.08)',
    			},
    			'prime-navy': {
    				DEFAULT: '#0B2E2B',
    				soft: '#123A36',
    				subtle: 'rgba(11, 46, 43, 0.05)',
    			},
    			'prime-gray': {
    				text: '#5F6669',
    				light: '#F2F7F8',
    			},
    			background: 'hsl(var(--background) / <alpha-value>)',
    			foreground: 'hsl(var(--foreground) / <alpha-value>)',
    			card: {
    				DEFAULT: 'hsl(var(--card) / <alpha-value>)',
    				foreground: 'hsl(var(--card-foreground) / <alpha-value>)'
    			},
    			popover: {
    				DEFAULT: 'hsl(var(--popover) / <alpha-value>)',
    				foreground: 'hsl(var(--popover-foreground) / <alpha-value>)'
    			},
    			primary: {
    				DEFAULT: 'hsl(var(--primary) / <alpha-value>)',
    				foreground: 'hsl(var(--primary-foreground) / <alpha-value>)'
    			},
    			secondary: {
    				DEFAULT: 'hsl(var(--secondary) / <alpha-value>)',
    				foreground: 'hsl(var(--secondary-foreground) / <alpha-value>)'
    			},
    			muted: {
    				DEFAULT: 'hsl(var(--muted) / <alpha-value>)',
    				foreground: 'hsl(var(--muted-foreground) / <alpha-value>)'
    			},
    			accent: {
    				DEFAULT: 'hsl(var(--accent) / <alpha-value>)',
    				foreground: 'hsl(var(--accent-foreground) / <alpha-value>)'
    			},
    			destructive: {
    				DEFAULT: 'hsl(var(--destructive) / <alpha-value>)',
    				foreground: 'hsl(var(--destructive-foreground) / <alpha-value>)'
    			},
    			border: 'hsl(var(--border) / <alpha-value>)',
    			input: 'hsl(var(--input) / <alpha-value>)',
    			ring: 'hsl(var(--ring) / <alpha-value>)',
    			chart: {
    				'1': 'hsl(var(--chart-1) / <alpha-value>)',
    				'2': 'hsl(var(--chart-2) / <alpha-value>)',
    				'3': 'hsl(var(--chart-3) / <alpha-value>)',
    				'4': 'hsl(var(--chart-4) / <alpha-value>)',
    				'5': 'hsl(var(--chart-5) / <alpha-value>)'
    			},
    			sidebar: {
    				DEFAULT: 'hsl(var(--sidebar-background) / <alpha-value>)',
    				foreground: 'hsl(var(--sidebar-foreground) / <alpha-value>)',
    				primary: 'hsl(var(--sidebar-primary) / <alpha-value>)',
    				'primary-foreground': 'hsl(var(--sidebar-primary-foreground) / <alpha-value>)',
    				accent: 'hsl(var(--sidebar-accent) / <alpha-value>)',
    				'accent-foreground': 'hsl(var(--sidebar-accent-foreground) / <alpha-value>)',
    				border: 'hsl(var(--sidebar-border) / <alpha-value>)',
    				ring: 'hsl(var(--sidebar-ring) / <alpha-value>)'
    			}
    		},
    		keyframes: {
    			'collapsible-down': {
    				from: {
    					height: '0'
    				},
    				to: {
    					height: 'var(--reka-collapsible-content-height)'
    				}
    			},
    			'collapsible-up': {
    				from: {
    					height: 'var(--reka-collapsible-content-height)'
    				},
    				to: {
    					height: '0'
    				}
    			}
    		},
    		animation: {
    			'collapsible-down': 'collapsible-down 0.2s ease-out',
    			'collapsible-up': 'collapsible-up 0.2s ease-out'
    		}
    	}
    },

    plugins: [forms, require("tailwindcss-animate")],
};
