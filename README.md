# Paradoxo Vitrine

Plugin WordPress **open-source (GPL-2.0-or-later)** e **100% gratuito** desenvolvido pela **Paradoxo Labs** para gerenciamento leve de espaços patrocinados, banners próprios e tags de mídia de terceiros — **compatível com cache de página**, **zero CLS** e **métricas leves agregadas**.

> **Status:** v0.1.0 (MVP em desenvolvimento). Consulte o [PLANO.md](PLANO.md) para o roadmap completo.

## Principais recursos (planejados e implementados)

- **v0.1 (MVP — pronto):**
  - CPT **Vitrine** no WP Admin para gerenciar campanhas sem tocar em código.
  - **Espaços nomeados** configuráveis via filtro (`pxv_slots`), prontos para portais de notícias (`topo_1`, `topo_2`, `meio_1`, `meio_2`, `interno_1`, `interno_2`, `lateral_1`, `lateral_2`).
  - **2 tipos de criativo:** imagem própria (desktop + mobile opcional + link + `alt`) **ou** tag de terceiro (ex.: Metrike, AdSense, GAM).
  - **Agendamento automático** (data de início e fim) + status **Ativo / Pausado** + filtro por dispositivo.
  - **Anti-CLS e classes neutras** (`pxv-*`), além de `preconnect` único automático no `<head>` para tags de terceiro (sem alterar ou camuflar o script).
  - Renderização via função `pxv_render_slot( 'topo_1' )` ou shortcode `[paradoxo_vitrine slot="topo_1"]`.
- **v0.2:** tabela agregada diária (`pxv_daily`), medição *cache-safe* (`IntersectionObserver` + `navigator.sendBeacon`) e painel de relatórios com exportação CSV.
- **v0.3:** link público somente leitura por token para envio ao anunciante + eventos opcionais no GA4.
- **v1.0:** `readme.txt` no padrão oficial, i18n completo, testes e preparação para publicação no diretório `wordpress.org/plugins/`.

## Requisitos

- WordPress 6.0+
- PHP 8.1+
- Zero dependências externas pagas.

## Licença

[GPL-2.0-or-later](https://www.gnu.org/licenses/gpl-2.0.html) — Paradoxo Labs.
