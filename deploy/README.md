# Homologação — hml.imania.com.br

O workflow publica exclusivamente `wp-content/themes/imania-store` e
`wp-content/plugins/imania-pricing-engine`. `push` na `main` (incluindo merges)
publica automaticamente; execução manual aceita somente `main`. PRs apenas validam.
CSS/JS compilados precisam estar commitados. Nenhum banco, upload, plugin de
terceiros, `wp-config.php` ou `.htaccess` entra no pacote recorrente.

## Configuração inicial (uma vez)

1. No cPanel, confirmar `hml.imania.com.br` com diretório próprio e HTTPS válido.
   Esta conta já possui uma instalação HML: preservar seus arquivos e banco antes
   da migração. Não sobrescrever o banco existente; criar banco e usuário próprios
   para a nova cópia. Alterar apenas a HML para PHP 8.2 (versão do XAMPP) ao
   publicar a nova instalação; não mudar o PHP do domínio principal.
2. Copiar o WordPress local, plugins e uploads. Excluir `.git`, `.github`, `.vscode`,
   `.agents`, caches, logs e backups. Copiar configuração adaptada, nunca reutilizar
   as credenciais locais. Exportar/importar o banco usando arquivos privados fora
   do document root. Remover o dump após a importação validada.
3. Definir `WP_ENVIRONMENT_TYPE=staging`, URLs HTTPS da HML, salts novos e banco
   exclusivo. Manter cron e acesso público bloqueados durante a preparação.
   Substituir as URLs com `wp search-replace` (primeiro `--dry-run`, respeitando
   serialização e sem substituir GUIDs), definir `blog_public=0` e regenerar links.
4. Desativar webhooks e tarefas herdadas que atinjam sistemas reais. Configurar
   pagamentos em sandbox; gateways sem sandbox ficam desativados. Instalar o
   capturador de e-mails da HML antes de liberar WordPress/cron ao público.
   Testar credenciais sandbox, frete, produto, login, carrinho e checkout.
   Copiar `deploy/bootstrap/imania-hml-guard.php` para `wp-content/mu-plugins/`.
   Criar uma pasta privada fora do document root (modo 700, gravável pelo PHP) e
   definir `IMANIA_HML_MAIL_DIR` no `wp-config.php` com seu caminho absoluto.
   O guard captura `wp_mail` em arquivos privados (modo 600), bloqueia webhooks
   WooCommerce e força sandbox no Mercado Pago/Melhor Envio. Pagamentos ficam
   indisponíveis até cadastrar as credenciais de teste no painel do Mercado Pago.
   Apenas checkout de cartão/Pro do Mercado Pago será liberado para teste; Pix
   manual não simula cobrança e permanece desativado. Os e-mails capturados podem
   ser inspecionados via SSH; nunca expor essa pasta pela web.
5. SSH/Shell liberado pela hospedagem: conta com `jailshell`, porta `215`.
   Conferir `bash`, `cp`, `mv`, `tar`, `curl` e `flock` no SSH do cPanel.
   O deploy usa troca de diretórios e não depende de `rsync`.
   A conta precisa poder escrever nas duas pastas de código. Não usar root.
6. Criar uma chave SSH exclusiva para Actions e autorizar sua chave pública no
   cPanel. Não versionar a chave privada. Validar o fingerprint da chave do servidor
   através do terminal autenticado do cPanel antes de gravar `SSH_KNOWN_HOSTS`.
   `ssh-keyscan` sozinho não autentica o servidor.
7. Pelo SSH autenticado, criar `$HOME/.imania-deploy-hml` com modo 700 e o arquivo
   `target` com modo 600. Seu único conteúdo deve ser o caminho absoluto canônico
   do WordPress HML, obtido por `realpath`. O estado fica fora do document root.
   Esse arquivo é a autorização local do destino; não o gerar automaticamente no CI.
8. No GitHub, criar Environment `hml`, com deployment branches limitadas a `main`.
   Configurar os valores abaixo. Não habilitar produção neste workflow.

| Tipo | Nome | Valor |
| --- | --- | --- |
| Secret | `SSH_HOST` | Hostname ou IPv4 do servidor cPanel |
| Secret | `SSH_PORT` | Porta SSH confirmada na hospedagem |
| Secret | `SSH_USER` | Usuário cPanel |
| Secret | `SSH_PRIVATE_KEY` | Chave privada exclusiva do deploy |
| Secret | `SSH_KNOWN_HOSTS` | Entrada OpenSSH verificada, incluindo porta quando não for 22 |
| Variable | `HML_PATH` | Document root absoluto e canônico da HML, dentro de `/home/` |

## Publicação e recuperação

O CI valida PHP 8.2, scripts e testes de integração antes de publicar. Usa ações
fixadas por SHA, permissões de leitura e verificação estrita do host SSH. O GitHub
serializa publicações; um lock no servidor também impede execuções simultâneas.

Cada execução guarda as duas pastas anteriores em
`$HOME/.imania-deploy-hml/backups/<run>-<attempt>-<commit>/` e substitui
somente essas duas pastas por renomeação de diretórios. Arquivos removidos do Git são removidos apenas nessas pastas.
As verificações exigem HTTP 200 na home/login e o SHA correto no marcador do tema;
redirecionamento à produção não conta como sucesso. Falhas ou sinais tratados
restauram ambas as pastas e mantêm o registro do commit anterior.

Backups ficam privados e não são apagados automaticamente. Após validar uma versão,
o operador pode remover backups antigos, conservando pelo menos os três últimos.
O SHA vigente fica em `$HOME/.imania-deploy-hml/current`. O marcador público
`wp-content/themes/imania-store/deploy-version.txt` contém somente o SHA.

Se a conexão cair, conferir o resultado no servidor antes de repetir o workflow.
Uma interrupção abrupta do servidor (`SIGKILL`, falta de disco/energia) pode impedir
o rollback automático. Nesse caso, obter o lock `deploy.lock` e restaurar as duas
pastas do backup correspondente: mover cada pasta atual para uma área privada
e copiar a respectiva pasta de backup com `cp -a`, usando exclusivamente os
dois destinos acima; restaurar também `current` a partir de `previous-release`.
Nunca substituir a raiz WordPress. Reexecutar o job gera um novo attempt.

O GitHub pode substituir uma execução ainda pendente por outra mais recente;
o código em execução não é cancelado. O objetivo é publicar o estado mais recente
da `main`, sem sobreposição de escrita no servidor.

## Validação

```sh
python3 -m unittest discover -s deploy/tests -v
bash -n deploy/publish.sh deploy/remote.sh
shellcheck deploy/publish.sh deploy/remote.sh
```

Testes isolados exercitam troca real de diretórios, falha entre as duas trocas, preservação de dados, remoção delimitada,
segundo deploy, rollback, lock concorrente, destino incorreto, symlinks e traversal.
No servidor, validar também HTTPS, mídia, login, carrinho, preço PF/PJ e pagamento
sandbox. Nenhum teste deve gerar cobrança ou e-mail real para clientes.

Produção será configurada separadamente após validação da HML. Não trocar apenas
o hostname deste workflow: criar ambiente e autorização de destino próprios e
preservar o banco de produção.

## Estado da implantação inicial — 10/12/2026

- SSH confirmado na porta 215 com chave exclusiva e fingerprint verificado pelo
  terminal autenticado do cPanel. Environment `hml` limitado à `main`.
- Banco dedicado `imani0222490_hml2026`. A instalação e o banco antigos da HML
  são preservados; nenhum dado de produção é substituído.
- A origem local veio sem índices nem `AUTO_INCREMENT`. A cópia HML teve a
  estrutura do WordPress, WooCommerce e Action Scheduler restaurada a partir
  das versões instaladas. O histórico técnico do Action Scheduler (cerca de
  7 GB) não foi copiado; seu esquema foi mantido. O banco local não foi alterado.
  A origem também não continha as tabelas `woocommerce_order_items`,
  `woocommerce_order_itemmeta` e `woocommerce_attribute_taxonomies`. Foram
  criadas vazias conforme o esquema instalado; os itens de pedidos históricos
  ausentes na origem não foram reconstruídos nem obtidos da produção.
- Captura privada de e-mail em `/home/imani0222490/.imania-bootstrap-20261210/mail`.
  Cron e execução assíncrona de tarefas herdadas ficam desativados.
- Validação de pagamentos adiada pelo responsável. Mercado Pago, Pix manual e
  Melhor Envio ficam desativados até configurar as credenciais sandbox e testar.
  Os arquivos dos plugins permanecem instalados. Não reativar com credenciais
  reais. LiteSpeed Cache também fica desativado nesta preparação.
- Novas publicações usam exclusivamente o conteúdo versionado na `main`.
  Alterações locais em outras branches não são incluídas automaticamente.
