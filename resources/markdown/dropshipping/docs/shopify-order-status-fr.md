---
title: Vos commandes Shopify et leur statut
summary: Comment les commandes de votre boutique Shopify nous parviennent, comment elles sont payées, ce que signifie chaque statut, pourquoi une commande peut rester Submitted ou ne pas arriver du tout, et ce que nous renvoyons à Shopify.
date: 2026-10-21
source_date: 2026-09-25
tags: shopify, commandes, statut, paiement, submitted, non payé, demande de traitement
category: orders
series: shopify
order: 4
shops: awd, dssk, dse
---

<aside class="tldr">
Quand un client achète un produit connecté dans votre boutique Shopify, Shopify nous envoie une demande de traitement et la commande apparaît dans <b>Commandes</b> de votre canal. Nous la payons depuis votre solde, puis depuis votre carte enregistrée. Une commande payée part vers notre entrepôt d'elle-même. Une commande que nous n'avons pas pu payer reste <b>Soumis</b> et <b>Non payé</b> jusqu'à ce que vous la payiez. Quand nous l'envoyons, nous la marquons traitée dans Shopify avec le numéro de suivi.
</aside>

## Comment une commande nous parvient

1. Un client achète l'un de vos produits connectés sur Shopify.
2. Shopify envoie une demande de traitement pour ces articles à l'emplacement <b>aiku-</b>.
3. Nous acceptons la demande et créons la commande dans votre canal. Vous la trouvez sous votre canal, <b>Commandes</b>.

Seuls les produits connectés dans <b>Mes produits</b> peuvent nous parvenir. Si une commande contient certains de nos produits et certains des vôtres, nous acceptons nos produits et vous envoyez le reste vous-même.

## Comment la commande est payée

Nous essayons de payer chaque nouvelle commande tout de suite :

1. D'abord avec votre solde.
2. Si le solde ne suffit pas, avec les cartes enregistrées sous <b>Cartes enregistrées</b>, selon votre ordre de priorité.

Si le paiement fonctionne, la commande part vers notre entrepôt d'elle-même. Sinon, la commande attend et nous vous envoyons un e-mail indiquant qu'elle est en attente. C'est le plus souvent parce qu'aucune carte n'est enregistrée. Pour éviter que cela se reproduise, enregistrez une carte : voir [Cartes de paiement et options](/docs/payment-cards-and-options).

## Payer une commande en attente

Une commande que nous n'avons pas pu payer affiche <b>Non payé</b> à côté de son numéro et reste <b>Soumis</b>.

1. Rechargez votre solde d'au moins le montant dû, depuis <b>Recharger</b> dans le menu.
2. Ouvrez votre canal, <b>Commandes</b>, et ouvrez la commande.
3. Appuyez sur <b>Payer ... avec solde</b>. Le bouton ne s'affiche que quand votre solde couvre le montant dû.

La commande part alors vers notre entrepôt d'elle-même.

<!-- screenshot: une commande non payée avec le libellé Unpaid et le bouton Pay with balance -->

## Ce que signifie chaque statut

- <b>Soumis</b> : nous avons la commande. Si elle affiche aussi <b>Non payé</b>, elle attend votre paiement.
- <b>Dans l'entrepôt</b> : payée et en attente de préparation.
- <b>En traitement</b> : en cours de préparation.
- <b>En attente</b> : l'entrepôt a dû suspendre la commande un moment avant de pouvoir continuer.
- <b>Préparé</b>, <b>En cours d'emballage</b>, <b>Emballé</b> : le colis est en cours de préparation.
- <b>Finalisé</b> : facturée et prête à partir.
- <b>Expédié</b> : envoyée. Si certains articles n'ont pas pu être envoyés, vous voyez <b>Modified</b> et l'argent correspondant est remboursé automatiquement.
- <b>Annulé</b> : la commande ne sera pas envoyée. La raison est affichée en haut de la commande.

Pour en savoir plus sur la page de commande, voir [Consulter vos commandes](/docs/reviewing-orders).

## Ce que nous renvoyons à Shopify

- Quand la commande est expédiée, nous la marquons traitée dans Shopify avec le numéro de suivi et le lien. Shopify prévient votre client.
- Quand un colis que nous avons envoyé avec GLS ou CTT depuis l'Espagne est livré, nous le marquons aussi <b>Livré</b> dans Shopify, en général dans l'heure qui suit la livraison par le transporteur. Vous ne pouvez pas le faire vous-même dans Shopify ; c'est nous qui l'envoyons.
- Quand une commande est annulée, nous indiquons à Shopify que nous ne l'enverrons pas : nous fermons la demande, ou nous la refusons si nous ne l'avions pas encore acceptée. La commande reste ouverte et payée dans votre Shopify, car nous n'annulons ni ne remboursons jamais de commandes dans votre boutique. Pour rembourser votre client, ouvrez la commande dans Shopify et choisissez <b>Plus d'actions → Annuler la commande</b>. Sur une commande annulée, vous pouvez appuyer sur le bouton de synchronisation (<b>Synchroniser l’état de la commande</b>) pour renvoyer l'annulation à Shopify si besoin.

## Une commande n'est pas dans mes Orders

Ouvrez le canal et appuyez sur <b>Récupérer les commandes</b>. <b>Vérifie sur Shopify les commandes qui ne nous sont pas encore parvenues</b> : cela regarde les commandes récentes non traitées et rapatrie celles pour notre emplacement. S'il n'y a rien de nouveau, vous voyez <b>Aucune nouvelle commande</b>. Vous pouvez réessayer après quelques minutes. Si Shopify a une commande pour notre emplacement qui ne nous a jamais été envoyée, le message la nomme et vous demande d'en demander le traitement dans Shopify : ouvrez la commande dans Shopify et appuyez sur <b>Request fulfillment</b>. Elle nous parvient peu après. Pour éviter que cela se reproduise, laissez Shopify demander le traitement automatiquement pour notre emplacement <b>aiku-</b>.

Si la commande ne remonte toujours pas, vérifiez ces points :

- Les produits sont connectés (poignée de main verte) dans <b>Mes produits</b>.
- Les articles sont stockés à l'emplacement <b>aiku-</b> dans Shopify, et cet emplacement figure dans votre profil d'expédition. Voir [L'emplacement de traitement AW dans Shopify](/docs/shopify-fulfilment-location).
- La commande n'a pas déjà été traitée dans Shopify, ou envoyée vers un autre emplacement.

## En cas de problème

**Une commande annulée indique « Fulfilment request declined: The items can't be fulfilled because you don't have the items in your portfolio. »** Aucun produit de la commande n'est connecté dans <b>Mes produits</b>. Ajoutez-les et connectez-les, puis redemandez le traitement dans Shopify.

**Une commande annulée indique « Fulfilment request declined: Order don't have shipping information ».** La commande dans Shopify n'a pas d'adresse de livraison. Ajoutez l'adresse dans Shopify et redemandez le traitement.

**La demande de traitement a été acceptée dans Shopify, mais je ne vois pas la commande à payer.** Ouvrez <b>Commandes</b> dans le canal : c'est là que les commandes venant de Shopify sont listées. Cherchez la commande avec <b>Non payé</b>, ou appuyez sur <b>Récupérer les commandes</b>.

**Ma commande de test sur Shopify n'est pas remontée.** Une commande de test ne nous parvient que si elle contient des produits connectés stockés à l'emplacement <b>aiku-</b>. Attention : une commande qui nous parvient est une vraie commande. Nous la payons et l'envoyons. Si vous en avez fait une par erreur, demandez-nous rapidement dans le chat de notre site de l'annuler. Nous ne pouvons annuler qu'avant son expédition.

**J'ai passé la commande manuellement chez vous, et Shopify affiche toujours Request fulfillment.** N'appuyez pas sur <b>Request fulfillment</b> : la demande nous parvient comme une nouvelle commande pour chaque produit connecté qu'elle contient, et nous la payons et envoyons un second colis. Tant que vous ne la demandez pas, rien ne nous parvient. Pour clôturer vous-même les articles dans Shopify, ouvrez la commande, cliquez sur <b>…</b> sur les articles non traités, choisissez <b>Change location</b> et sélectionnez un de vos propres emplacements au lieu de <b>aiku-</b>. Appuyez ensuite sur <b>Mark as fulfilled</b> et ajoutez le numéro de suivi de votre commande manuelle une fois que nous l'avons expédiée. La prochaine fois, connectez le produit dans <b>Mes produits</b> et appuyez sur <b>Request fulfillment</b> au lieu de commander manuellement.

**La commande reste Submitted et Unpaid.** Il n'y avait pas assez de solde et aucune carte n'a fonctionné. Payez-la comme indiqué dans <b>Payer une commande en attente</b>, et enregistrez une carte pour les prochaines.

**La commande indique « We cannot deliver to ... ».** Nous ne livrons pas ce pays depuis ce site. La commande n'est pas payée et n'est pas envoyée. Mettez à jour l'adresse de livraison, ou demandez-nous dans le chat de notre site.

**La commande est payée mais n'a pas bougé depuis longtemps.** Demandez-nous dans le chat de notre site, avec le numéro de commande. Le numéro de commande est la <b>Référence</b> dans <b>Commandes</b>.

<aside class="wayfinder"><strong>Où cliquer</strong>
<ul>
<li><b>Voir vos commandes Shopify :</b> <b>Canaux</b> → votre boutique Shopify → <b>Commandes</b>.</li>
<li><b>Payer une commande en attente :</b> ouvrez la commande → <b>Payer ... avec solde</b>.</li>
<li><b>Rapatrier une commande manquante :</b> ouvrez le canal → <b>Récupérer les commandes</b>.</li>
<li><b>Enregistrer une carte :</b> <b>Cartes enregistrées</b> dans le menu.</li>
</ul>
</aside>
