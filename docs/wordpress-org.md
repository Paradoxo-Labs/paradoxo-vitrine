# Guia de Publicação no WordPress.org — Paradoxo Vitrine

Checklist registrado na preparação da versão **`1.5.2`** (branch `feat/wporg-prep`).

## 1. Já preparado no repositório

- Licença `GPL-2.0-or-later`, prefixo único `pxv_`, `uninstall.php` e zero coleta de dados pessoais no banco.
- `readme.txt` com `Requires at least: 6.0`, `Tested up to: 7.2`, `Requires PHP: 8.1`, `Stable tag: 1.5.2` e seção `== Screenshots ==`.
- `load_plugin_textdomain()` removido (WordPress carrega traduções automaticamente desde a versão 4.6).
- JavaScript administrativo externo em `assets/js/pxv-admin.js` (sem `<script>` inline nem `onclick`/`onchange` nas telas de CPT, Relatórios e Espaços).
- Marca oficial **02A** validada via `python3 scripts/verify-brand.py`.
- Gerador de pacote limpo (sem `.git`, `docs/`, `scripts/` ou `PLANO.md`):

```bash
bash scripts/build-wporg-zip.sh
# Saída: dist/paradoxo-vitrine-<versao>.zip
```

## 2. Pendências antes de submeter

1. **Plugin Check (PCP):** instalar o plugin oficial *Plugin Check* em um WordPress limpo, testar `paradoxo-vitrine` e corrigir todos os erros reportados (avaliando avisos de `i18n`, escaping e queries `$wpdb->prepare`).
2. **Idioma das strings-fonte (opcional/recomendado):** avaliar conversão das strings-fonte para inglês com tradução `pt_BR` via GlotPress.
3. **Ativos do diretório (`assets/` no SVN do WordPress.org):**
   - `icon-128x128.png` e `icon-256x256.png` (a partir do símbolo **02A**).
   - `banner-772x250.png` e `banner-1544x500.png` (`PARADOXO | vitrine.`).
   - `screenshot-1.png`, `screenshot-2.png`, `screenshot-3.png` correspondendo à seção `== Screenshots ==` do `readme.txt`.
4. **Conta e 2FA:** criar/validar conta em `wordpress.org` com o usuário listado em `Contributors:` (`paradoxolabs`) e **2FA ativado**.
5. **Submissão e revisão:** enviar `dist/paradoxo-vitrine-<versao>.zip` em `https://wordpress.org/plugins/developers/add/`, aguardar a revisão humana e publicar a release aprovada no **SVN** oficial do diretório.

## 3. Pontos de atenção já conhecidos

- `includes/class-pxv-share.php` ainda mantém `onclick="window.print()"` e CSS inline no relatório público standalone — revisar caso o Plugin Check sinalize.
- Queries dinâmicas com `$table` / `{$col}` em `class-pxv-metrics.php`, `class-pxv-admin.php` e `class-pxv-cpt.php` devem ser conferidas no Plugin Check.
