# OpenIzi Payments for WooCommerce

[English](README.md) | **Português**

[![CI](https://github.com/IvanBila/openizi-for-woocommerce/actions/workflows/ci.yml/badge.svg)](https://github.com/IvanBila/openizi-for-woocommerce/actions/workflows/ci.yml)

Pagamentos WooCommerce em Moçambique através da [API OpenIzi](https://github.com/IvanBila/openizi) do Millennium bim.

Este não é um plugin oficial do Millennium bim.

> **Estado:** testado apenas com um banco simulado. Teste-o na sandbox do banco antes de aceitar pagamentos reais.

![Opções de pagamento, pedido de confirmação e referência de pagamento de serviços](docs/checkout.png)

## Opções de pagamento

| Opção                 | O que o cliente faz                                       | Reembolso no WooCommerce |
| --------------------- | --------------------------------------------------------- | ------------------------ |
| Referência IZI        | Confirma o pagamento no telemóvel (USSD)                  | Valor total              |
| QRCode SmartIZI       | Lê um código QR com a app SmartIZI                        | Valor total              |
| M-Pesa                | Introduz o PIN no telemóvel                               | Valor total              |
| e-Mola                | Introduz o PIN no telemóvel                               | Valor total              |
| Pagamento de Serviços | Paga com entidade e referência num ATM ou na app do banco | Não                      |

Funciona com o checkout clássico e com o checkout de blocos, em português e inglês.

## Requisitos

- WordPress 6.5, WooCommerce 8.3 e PHP 7.4, ou superior
- Moeda da loja definida como metical moçambicano (MZN)
- Um site público com HTTPS
- Um contrato OpenIzi com o Millennium bim: uma chave de subscrição e um código de contrato para cada ambiente

## Instalação

1. Descarregue o ficheiro [openizi-for-woocommerce.zip](https://github.com/IvanBila/openizi-for-woocommerce/releases/latest/download/openizi-for-woocommerce.zip) da versão mais recente.
2. No WordPress, vá a **Plugins → Adicionar → Carregar plugin**, carregue o ZIP e active o plugin.
3. Vá a **WooCommerce → Configurações → Pagamentos → OpenIzi** e introduza a chave de subscrição e o código de contrato da sandbox.
4. Seleccione apenas as opções de pagamento previstas no seu contrato.
5. Teste cada opção e depois mude o ambiente para produção.

## Configurações

Tudo é configurado no WordPress, em **WooCommerce → Configurações → Pagamentos → OpenIzi**. Não é preciso escrever código.

| Configuração                            | Notas                                                                                                             |
| --------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| Chave de subscrição, código de contrato | Fornecidos pelo banco, com campos separados para a sandbox e para a produção                                      |
| Opções de pagamento                     | As referências de pagamento de serviços também precisam de uma entidade                                           |
| URL do logótipo                         | Versão branca do logótipo oficial do banco. Se ficar vazio, o nome aparece em texto                               |
| Simulador da sandbox                    | O total da encomenda determina o resultado: 250 ou 500 falha, 300 ou 400 é rejeitado, qualquer outro valor é pago |
| URL de produção                         | O manual do banco não o indica. Confirme-o com o banco antes de entrar em produção                                |
| Entidade, dias para pagar               | A entidade de 5 caracteres atribuída pelo banco e o prazo de validade de cada referência                          |

### Opcional: credenciais no `wp-config.php`

Os programadores que preferem manter as credenciais fora da base de dados podem definir qualquer uma destas constantes. Cada uma substitui o respectivo campo nas configurações.

```php
define( 'OPENIZI_SANDBOX_SUBSCRIPTION_KEY', 'a-sua-chave' );
define( 'OPENIZI_SANDBOX_CONTRACT_CODE', '00000000' );
define( 'OPENIZI_PRODUCTION_SUBSCRIPTION_KEY', 'a-sua-chave' );
define( 'OPENIZI_PRODUCTION_CONTRACT_CODE', '00000000' );
```

## Como é confirmado um pagamento

1. O plugin envia o pedido de pagamento a partir do servidor. O navegador nunca recebe as credenciais.
2. O banco notifica o site em `/wp-json/openizi/v1/notification`. As notificações não são assinadas, por isso servem apenas para iniciar uma verificação.
3. O plugin pergunta ao banco o estado do pagamento e só conclui a encomenda se esta tiver sido paga com o mesmo valor e a mesma opção.
4. Os pagamentos pendentes também são verificados enquanto o cliente espera e, se não chegar nenhuma notificação, em segundo plano.

## Quando uma encomenda precisa de atenção

O WordPress mostra um aviso e as notas da encomenda explicam o motivo.

| Situação                                            | O que fazer                                                                |
| --------------------------------------------------- | -------------------------------------------------------------------------- |
| O banco não respondeu a um pedido de pagamento      | Confirme com o banco antes de pedir outro pagamento                        |
| A encomenda foi paga duas vezes                     | Reembolse o pagamento duplicado através do banco                           |
| O valor ou o total da encomenda não coincide        | Confirme o pagamento com o banco e depois conclua ou reembolse a encomenda |
| O banco não deu um resultado final ao fim de um dia | Confirme o pagamento com o banco                                           |

Depois, escolha **Marcar os pagamentos OpenIzi como revistos** nas acções da encomenda.

## Personalização

- Copie um ficheiro de `templates/openizi/` para `woocommerce/openizi/` no seu tema para alterar o respectivo HTML.
- Use os filtros `openizi_base_url` e `openizi_notification_url` para alterar o endereço da API ou o endereço enviado ao banco.

## Contribuir

Consulte [CONTRIBUTING.md](CONTRIBUTING.md) (em inglês). Comunique vulnerabilidades como descrito em [SECURITY.md](SECURITY.md).

## Licença

[MIT](LICENSE). Os nomes e marcas Millennium bim, M-Pesa e e-Mola pertencem aos respectivos proprietários.
