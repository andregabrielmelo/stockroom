<?php

declare(strict_types=1);

// Category app/error: messages of errors returned to clients. Keys are the English source.
// tests/Unit/MessagesTest checks that every Yii::t('app/error', ...) in the code is here.

return [
    'A category with this name already exists.' => 'Já existe uma categoria com este nome.',
    'A product with this SKU already exists.' => 'Já existe um produto com este SKU.',
    'Add at least one line before confirming the order.' => 'Adicione ao menos um item antes de confirmar o pedido.',
    'An adjustment must change the stock.' => 'Um ajuste precisa alterar o estoque.',
    'Choose a category that exists and isn\'t deleted.' => 'Escolha uma categoria que exista e não tenha sido excluída.',
    'Choose a customer that exists and isn\'t deleted.' => 'Escolha um cliente que exista e não tenha sido excluído.',
    'Choose a product that exists and isn\'t deleted.' => 'Escolha um produto que exista e não tenha sido excluído.',
    'Confirm your email address before signing in. We can send the link again.' => 'Confirme seu endereço de email antes de entrar. Podemos enviar o link de novo.',
    'Every line needs a product that exists and isn\'t deleted.' => 'Cada item precisa de um produto que exista e não tenha sido excluído.',
    'Incorrect email or password.' => 'Email ou senha incorretos.',
    'Line {number}: choose a product and a quantity from 1 to {max}.' => 'Item {number}: escolha um produto e uma quantidade de 1 a {max}.',
    'Line {number}: each product goes on one line only.' => 'Item {number}: cada produto entra em um item só.',
    'Not enough stock to confirm this order.' => 'Não há estoque suficiente para confirmar este pedido.',
    'Only confirmed orders can be shipped; this one is {status}.' => 'Só pedidos confirmados podem ser enviados; este está {status}.',
    'Only draft and confirmed orders can be cancelled; this one is {status}.' => 'Só rascunhos e pedidos confirmados podem ser cancelados; este está {status}.',
    'Only draft orders can be changed; this one is {status}.' => 'Só rascunhos podem ser alterados; este está {status}.',
    'Only draft orders can be confirmed; this one is {status}.' => 'Só rascunhos podem ser confirmados; este está {status}.',
    'Only {available} can be removed: {reserved} of the {onHand} on hand are reserved for confirmed orders.' => 'Só {available} podem ser retirados: {reserved} dos {onHand} em estoque estão reservados para pedidos confirmados.',
    'Send up to {max} lines, each a product_id and a quantity.' => 'Envie até {max} itens, cada um com product_id e quantity.',
    'Someone else changed this item. Reload it and try again.' => 'Outra pessoa alterou este item. Recarregue-o e tente novamente.',
    'The current password is incorrect.' => 'A senha atual está incorreta.',
    'The data is invalid.' => 'Os dados são inválidos.',
    'The Idempotency-Key header must be 1 to 64 visible ASCII characters.' => 'O cabeçalho Idempotency-Key deve ter de 1 a 64 caracteres ASCII visíveis.',
    'This account is disabled.' => 'Esta conta está desativada.',
    'This email address is already in use.' => 'Este endereço de email já está em uso.',
    'This Idempotency-Key was already used for a different request.' => 'Este Idempotency-Key já foi usado em outra requisição.',
    'This item doesn\'t exist.' => 'Este item não existe.',
    'This link is invalid or has expired.' => 'Este link é inválido ou expirou.',
    'Too many guest sign-ins from this address. Try again in an hour.' => 'Muitas entradas como visitante deste endereço. Tente de novo em uma hora.',
    'Too many guests are trying Stockroom right now. Try again later.' => 'Há visitantes demais testando o Stockroom agora. Tente de novo mais tarde.',
    'Unknown name in {attribute}: {name}.' => 'Nome desconhecido em {attribute}: {name}.',
    'Use a price of at least 0, with up to 2 decimal places.' => 'Use um preço de pelo menos 0, com até 2 casas decimais.',
    'Use letters, digits, dots, dashes and underscores.' => 'Use letras, dígitos, pontos, hifens e sublinhados.',
    'You are not allowed to do this.' => 'Você não tem permissão para fazer isso.',
    'You can\'t disable your own account.' => 'Você não pode desativar a sua própria conta.',
    'You can\'t do this to your own account.' => 'Você não pode fazer isso com a sua própria conta.',
    'You can\'t remove your own admin role.' => 'Você não pode remover o seu próprio papel de administrador.',
    '{sku}: {available} available, {quantity} ordered.' => '{sku}: {available} disponíveis, {quantity} pedidos.',
];
