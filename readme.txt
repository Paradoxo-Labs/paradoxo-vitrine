=== Paradoxo Vitrine ===
Contributors: paradoxolabs
Tags: banners, ads, sponsors, analytics, lightweight
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Gerenciamento leve, gratuito e open-source de espaços patrocinados, banners próprios e tags de mídia — compatível com cache e focado em performance.

== Description ==

**Paradoxo Vitrine** é um plugin WordPress gratuito e open-source criado pela **Paradoxo Labs** para portais de notícias, blogs e sites de conteúdo que precisam gerenciar espaços patrocinados e tags de mídia de terceiros sem pesar no banco de dados nem quebrar o cache de página.

Principais recursos:

* **Espaços nomeados e extensíveis** via filtro `pxv_slots` (`topo_1`, `topo_2`, `meio_1`, `meio_2`, `interno_1`, `interno_2`, `lateral_1`, `lateral_2`).
* **Dois tipos de criativo:** imagem própria responsiva (`<picture>` desktop/mobile + link `rel="sponsored"`) ou tag de terceiro preservada intacta para auditoria (ex.: Metrike, AdSense, GAM).
* **Preconnect automático no `<head>`** para tags de terceiros ativas.
* **Anti-CLS e classes neutras** (`pxv-*`).
* **Agendamento início/fim**, status Ativo/Pausado e filtro por dispositivo.
* **Métricas cache-safe:** tabela agregada diária (`pxv_daily`), `IntersectionObserver` (viewability MRC: ≥ 50% por 1s) e `navigator.sendBeacon`.
* **Privacidade:** zero coleta de IP, cookies ou dados pessoais.
* **Relatórios no WP Admin** com filtros, gráfico leve em HTML/CSS puro e exportação CSV.
* **Link público somente leitura por token** para enviar ao anunciante + eventos opcionais `pxv_view` / `pxv_click` no GA4.

== Installation ==

1. Envie a pasta `paradoxo-vitrine` para `/wp-content/plugins/` ou instale o `.zip` em **Plugins → Adicionar novo**.
2. Ative o plugin no painel **Plugins**.
3. Acesse **Vitrine** no menu lateral para cadastrar suas campanhas.
4. Exiba um espaço via shortcode `[paradoxo_vitrine slot="topo_1"]` ou no tema via `pxv_render_slot( 'topo_1' )`.

== Changelog ==

= 1.0.0 =
* Primeira versão estável open-source (GPL-2.0-or-later).
* CPT Vitrine, metaboxes, agendamento, preconnect automático, métricas agregadas cache-safe, relatórios no WP Admin com CSV, link compartilhável por token e integração opcional com GA4.
