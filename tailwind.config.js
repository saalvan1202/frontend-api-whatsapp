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
    			sans: ['"IBM Plex Sans"', ...defaultTheme.fontFamily.sans],
    			display: ['"Chakra Petch"', '"IBM Plex Sans"', ...defaultTheme.fontFamily.sans]
    		},
    		borderRadius: {
    			lg: 'var(--radius)',
    			md: 'calc(var(--radius) - 2px)',
    			sm: 'calc(var(--radius) - 4px)',
    			'brand-md': '10px',
    			'brand-lg': '16px'
    		},
    		boxShadow: {
    			'cta': '0 8px 20px rgba(123, 30, 46, 0.22)',
    			'cta-hover': '0 12px 28px rgba(123, 30, 46, 0.32)',
    			'navy': '0 10px 30px rgba(36, 26, 28, 0.15)',
    			'soft': '0 1px 2px rgba(36, 26, 28, 0.04), 0 8px 24px rgba(36, 26, 28, 0.06)',
    		},
    		colors: {
    			// Identidad Prime Code (Paleta y tipografía)
    			cacao: { DEFAULT: '#241A1C', soft: '#3A2B2E' },
    			// Tokens que cambian con el tema (ver --ink / --surface en app.css)
    			ink: 'rgb(var(--ink) / <alpha-value>)',
    			surface: { DEFAULT: 'rgb(var(--surface) / <alpha-value>)', 2: 'rgb(var(--surface-2) / <alpha-value>)' },
    			// vino DEFAULT cambia con el tema: Rojo Vino en claro, Vino Claro en oscuro (--vino en app.css)
    			vino: { DEFAULT: 'rgb(var(--vino) / <alpha-value>)', hover: '#651826', claro: '#D0485E', chart: '#A82B40', subtle: 'rgb(var(--vino) / 0.1)' },
    			celeste: { DEFAULT: '#86C1FF', hover: '#6AB1FF', chart: '#4A94E3', subtle: 'rgba(134, 193, 255, 0.18)' },
    			crema: { DEFAULT: '#F2E8DA', light: '#FAF6F0' },
    			// Alias heredados: prime-red = Rojo Vino, prime-navy = Cacao Noche
    			'prime-red': {
    				DEFAULT: '#7B1E2E',
    				hover: '#651826',
    				subtle: 'rgba(123, 30, 46, 0.08)',
    			},
    			'prime-navy': {
    				DEFAULT: '#241A1C',
    				soft: '#3A2B2E',
    				subtle: 'rgba(36, 26, 28, 0.05)',
    			},
    			'prime-gray': {
    				text: '#6E6264',
    				light: '#FAF6F0',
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
