# Restaurant OS — Official UI/UX Color System

All web interfaces (Laravel Blade, Vue 3, Tailwind CSS) and mobile interfaces (Flutter Manager & Kitchen Display) consume this centralized semantic design system.

## 1. Core Palette Tokens
| Token | Hex | CSS Variable | Purpose |
|---|---|---|---|
| Primary | `#3B82F6` | `--ros-primary` | Brand actions, primary CTAs, active navigation |
| Success | `#10B981` | `--ros-success` | Healthy states, verified payments, ready status |
| Warning | `#F59E0B` | `--ros-warning` | Pending reviews, preparation timers |
| Danger | `#EF4444` | `--ros-danger` | Errors, rejections, cancellations, suspensions |
| Info | `#06B6D4` | `--ros-info` | Informational banners, confirmed orders |
| Background Light | `#F8FAFC` | `--ros-bg-light` | Light workspace canvas |
| Surface Light | `#FFFFFF` | `--ros-surface-light` | Cards, panels, modals in light mode |
| Text Primary | `#0F172A` | `--ros-text-primary` | Headings and high-contrast body text |
| Text Secondary | `#64748B` | `--ros-text-secondary` | Captions, metadata, helper labels |
| Border | `#E2E8F0` | `--ros-border` | Card hairlines and table dividers |
| Background Dark | `#0F172A` | `--ros-bg-dark` | KDS, Developer Portal, and dark theme canvas |

## 2. Semantic Order Status Palette
Every status badge MUST pair its semantic color with a readable localized label and a Lucide/vector icon (never color alone, never emojis):
- `NEW`: `#3B82F6`
- `PENDING`: `#8B5CF6`
- `CONFIRMED`: `#06B6D4`
- `PREPARING`: `#F59E0B`
- `READY`: `#10B981`
- `DELIVERED`: `#059669`
- `CANCELLED`: `#EF4444`
- `LATE`: `#DC2626`
