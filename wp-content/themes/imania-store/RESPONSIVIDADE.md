# Proporções e responsividade

Alterações da branch `fix/frontend-proporcoes-responsivo`, criada diretamente de `origin/HML` (`9596384b1ba530a685bc49ff22f2c5581b078058`). A implementação original foi validada nessa base; a integração para deploy está descrita abaixo.

## Compilar

Requer Node.js 18+ e npm. Na raiz do projeto:

```sh
npm run compile:css --prefix wp-content/themes/imania-store
```

O comando usa Dart Sass **1.77.8**, com versão fixada no script. O primeiro uso precisa de acesso ao registro npm; não depende de Sass global nem de `node-sass`. Gera CSS expandido e minificado, sem source maps, para `main`, `conta`, `single-product`, `cart`, `checkout` e os parciais CSS já distribuídos pelo tema.

Para acompanhar edições:

```sh
npm run watch --prefix wp-content/themes/imania-store
```

O modo watch atualiza os arquivos expandidos. Execute `compile:css` ao terminar para atualizar também os minificados. Edite os SCSS, não os CSS gerados.

## Organização

- `assets/css/_tokens.scss`: escala fluida de títulos, textos, campos, margens e controles.
- `assets/css/main.scss`: base e importação única dos módulos globais. Não há imports de SCSS no CSS entregue ao navegador.
- `assets/css/_layout.scss`: regras compartilhadas de layout, cabeçalho, cards, favoritos, área do cliente, modais e templates padrão.
- `assets/css/{conta,single-product,cart,checkout}.scss`: particularidades das páginas, carregadas pelo mecanismo existente do tema.
- `scripts/build-css.mjs`: compilação reproduzível.

Com fonte padrão de 16 px, títulos de página variam de 26 a 36 px, títulos de seção de 22 a 30 px e títulos de cards de 14 a 16 px. Corpo e campos usam 16 px; textos secundários, 14 px. A fonte do navegador é preservada.

As grades usam duas colunas no celular, três a partir de 768 px e quatro a partir de 992 px. Imagens dos cards são quadradas e usam `object-fit: contain`. Com texto ampliado e espaço insuficiente, container queries permitem uma coluna e reorganizam as ações. Os controles do cabeçalho mantêm uma área mínima de 44 px; textos e links podem crescer e quebrar linha.

O produto usa frações no grid, galeria limitada pela própria coluna e uma coluna abaixo de 992 px. Modais e carrinho lateral respeitam a viewport dinâmica e possuem rolagem interna. O teclado permanece no diálogo aberto e volta ao acionador ao fechar.

As alterações de PHP são restritas a classes do grid e markup do cabeçalho. As mudanças de JavaScript tratam do dimensionamento da galeria e da navegação por teclado. Não foram alterados autenticação, contratos AJAX, preços, frete, regras de compra, configuração local ou plugins.

## Validação local — 10/12/2026

- Chromium: 320, 360, 390, 430, 767, 768, 991, 992, 1024, 1366, 1440 e 1920 px.
- Home, login, produto, carrinho vazio e preenchido, 404 original da HML, catálogo, busca, perfil, pedidos, favoritos e checkout.
- Acesso como visitante e com as contas PF e PJ de teste fornecidas. O checkout completo foi exercitado com a conta PJ, sem criar pedido.
- Menu/submenu, foco e Escape, modal de login, carrinho lateral, alternância PF/PJ, erro de formulário vazio, favoritos, galeria com oito imagens, quantidade, adição e remoção do carrinho e etapas de dados/pagamento/revisão.
- Conteúdo longo simulado nos cards, preços e texto a 200%; sem redução global de fonte ou zoom CSS.
- Compilação Dart Sass, `git diff --check`, sintaxe dos dois JavaScript alterados e `php -l` nos cinco PHP alterados.

Capturas de antes/depois da home da HML em 390, 768, 1366 e 1920 px, capturas das outras páginas e relatórios JSON estão em `workspace/frontend-review`, fora do versionamento. Abra `workspace/frontend-review/index.html` na raiz do projeto.

### Limitações e problemas existentes

- Os links amigáveis locais retornam 404 do Apache. A validação usou URLs WordPress por query string; o envio do formulário de atualização do carrinho foi encaminhado pelo navegador de teste à query equivalente, sem editar servidor, rotas ou `.htaccess`.
- O Figma não disponibilizou as medidas das camadas ao conector. A escala segue o plano aprovado e os componentes existentes; não representa extração exata do desenho.
- O banco local não possui produtos variáveis para testar seleção de variações. A conta de teste não fornece pedidos preenchidos para validar todos os estados do histórico.
- Existem textos com codificação incorreta na área do cliente e uma imagem de conteúdo indisponível (`seguro-.png`) no checkout. São problemas anteriores a este ajuste; o conteúdo foi preservado.
- PHPCS/WPCS não está instalado no ambiente. A sintaxe PHP foi verificada, mas a análise WPCS permanece pendente.
- Não houve teste em dispositivos físicos, Safari/Firefox nem transação real de pagamento.

## Integração para homologação — 14/12/2026

Os ajustes de responsividade foram aplicados sobre a `main` (base `68eaf1c`), preservando catálogo, página 404, inicialização de cards carregados por AJAX e regras de autenticação existentes na `main`. Os CSS expandidos e minificados foram recompilados a partir dos SCSS integrados. O deploy publica o tema e o plugin autorizados, sem importar novamente o banco ou os uploads.
