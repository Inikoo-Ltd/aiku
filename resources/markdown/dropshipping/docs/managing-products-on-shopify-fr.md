---
title: Gérer les produits sur Shopify
summary: Ajoutez nos produits à votre canal Shopify, créez-les dans votre boutique ou liez-les par SKU à des produits que vous vendez déjà, tenez le stock à jour, déliez-les ou retirez-les, et corrigez les erreurs d'import.
date: 2026-09-25
source_date: 2026-09-25
tags: shopify, produits, portefeuille, correspondance, sku, import, stock
category: products
series: shopify
order: 2
shops: awd, dssk, dse
---

<aside class="tldr">
Ouvrez votre canal Shopify et allez dans <b>Mes produits</b>. Appuyez sur <b>Ajouter des produits</b>, cochez les produits voulus et ajoutez-les. Puis, pour chaque produit, appuyez soit sur <b>Créer un nouveau produit</b> pour le créer dans Shopify, soit liez-le à un produit que vous vendez déjà avec <b>Associer à ce produit</b>. Une poignée de main verte signifie que le produit est connecté : nous tenons son stock à jour et vous envoyons ses commandes.
</aside>

## Avant de commencer

Votre canal Shopify doit être connecté, avec l'application installée. Voir [Connecter votre boutique Shopify](/docs/connecting-shopify). En attendant, <b>Mes produits</b> affiche <b>Cliquez ici pour installer</b> au lieu de vos produits.

## Ajouter des produits à votre canal

1. Ouvrez <b>Canaux</b> et cliquez sur votre boutique Shopify, ou choisissez-la dans le menu de gauche.
2. Ouvrez <b>Mes produits</b>. Vous pouvez aussi cliquer sur <b>Afficher tout</b> sur l'encadré <b>Produits</b> du tableau de bord du canal.
3. Appuyez sur <b>Ajouter des produits</b>. Une fenêtre s'ouvre : <b>Sélectionnez les produits à ajouter à la boutique</b>.
4. Tapez dans la zone de recherche. Utilisez les boutons <b>Produit</b>, <b>Département</b>, <b>Sous-département</b> ou <b>Famille</b> en dessous pour choisir ce que la liste affiche.
5. Cochez les produits voulus et appuyez sur <b>Ajouter</b>. Le bouton indique combien vous en avez coché.
6. La fenêtre se ferme et les produits sont ajoutés à votre liste.

<!-- screenshot: la fenêtre Select products to be added to shop avec quelques produits cochés -->

Les produits sont maintenant dans <b>Mes produits</b>. Ils ne sont pas encore dans Shopify : ils affichent une poignée de main rouge, <b>Non connecté</b>.

## Connecter chaque produit : créer ou faire correspondre

Chaque produit doit être connecté à un produit de votre boutique Shopify. Dans la liste, vous avez deux moyens.

**Create new product.** Nous créons un nouveau produit dans Shopify avec notre nom, description, images, SKU, code-barres, poids et prix. Utilisez-le pour les produits que vous ne vendez pas encore. Voir [Ce qu'il advient de vos descriptions de produits](/docs/product-descriptions-after-connecting).

**Match.** Utilisez-le quand vous vendez déjà ce produit dans Shopify, pour éviter un doublon. Nous cherchons un produit dans votre boutique avec le même SKU ou code-barres.

- Si nous en avons trouvé un, vous le voyez avec son image et son nom. Appuyez sur <b>Associer à ce produit</b>.
- Si ce n'est pas le bon, appuyez sur <b>Choisissez un autre produit dans votre boutique</b>.
- Si nous n'avons rien trouvé, appuyez sur <b>Associez-le à un produit existant dans votre boutique</b>. Une fenêtre liste les produits de votre boutique. Cherchez-y, choisissez le produit et appuyez sur <b>Lier ... à l'article sélectionné sur votre plateforme</b>.

Quand cela fonctionne, la poignée de main devient verte : <b>Produit connecté à Shopify</b>. Vous voyez le nom et l'image du produit Shopify à côté.

<!-- screenshot: une ligne de produit avec la correspondance suggérée, le bouton Match with this product et le bouton Create new product -->

Pour changer le lien plus tard, appuyez sur <b>Associer à un autre produit</b>.

## Plusieurs produits à la fois

Quand certains produits ne sont pas connectés, vous voyez <b>Vous avez ... produits pas encore synchronisés</b> au-dessus de la liste, avec deux boutons :

- <b>Tout importer comme nouveaux produits</b> : crée tous les produits dans Shopify. Une fenêtre affiche la progression.
- <b>Tout associer au produit par défaut</b> : lie chaque produit dont le SKU est déjà dans votre boutique Shopify. Les produits dont le SKU n'est pas dans votre boutique sont laissés tels quels.

Vous pouvez aussi cocher des produits dans la liste. Des boutons apparaissent au-dessus :

- <b>Créer un nouveau (...)</b> : crée les produits cochés dans Shopify. Il s'affiche quand au moins un produit coché n'est pas encore connecté.
- <b>Associer (...)</b> : lie les produits cochés à vos produits Shopify ayant le même SKU.
- <b>Modifier le prix (...)</b> : change le prix. Lisez d'abord l'avertissement dans [Ce qu'il advient de vos descriptions de produits](/docs/product-descriptions-after-connecting).
- <b>Dissocier (...)</b> et <b>Dissocier et supprimer (...)</b> : voir ci-dessous.

<b>Astuce :</b> commencez avec quelques produits. Vérifiez-les dans Shopify, puis faites le reste.

## Faire correspondre par SKU plutôt que créer de nouveaux produits

Si vous vendez déjà nos produits dans Shopify, donnez à chaque produit (ou variante) Shopify le même SKU que notre code produit avant de faire correspondre. Utilisez ensuite <b>Tout associer au produit par défaut</b>. Cela lie vos annonces existantes et n'en crée pas de nouvelles.

Si vous vendez plusieurs de nos produits comme les variantes d'un seul produit Shopify, par exemple un produit avec une variante par couleur, donnez à chaque variante le SKU de son produit. Il n'y a rien à activer : la correspondance lie chaque produit à la variante portant son SKU, et nous ne changeons jamais le prix, le SKU ou le code-barres de vos variantes. Chacune de ces variantes doit être en stock uniquement à l'emplacement <b>aiku-</b>. Retirez-lui dans Shopify tout autre emplacement, même un emplacement affichant 0, sinon la correspondance est refusée, car Shopify pourrait y envoyer ses commandes et elles ne nous parviendraient jamais.

Un produit Shopify avec une seule variante n'est pas lié de cette façon : la correspondance remplace sa variante par la nôtre. Si cette variante a ses propres options, comme la taille, nous gardons les options et leurs valeurs. Voir [Ce qu'il advient de vos descriptions de produits](/docs/product-descriptions-after-connecting).

## Trouver des produits dans la liste

Appuyez sur <b>Filtre</b> au-dessus de la liste pour n'afficher que les produits <b>En vente uniquement</b>, <b>Pas à vendre</b>, <b>Fin de série</b>, <b>Connecté à Shopify</b> ou <b>Non connecté</b>.

Chaque ligne affiche notre stock, le poids, la taille, le prix et le PVC. Un signe rouge sur la ligne signifie que le produit n'est pas en vente en ce moment, ou qu'il est arrêté. Les produits qui ne sont pas en vente ne peuvent pas être créés ou liés. Retirez les produits arrêtés de votre canal et de votre boutique Shopify.

## Stock, poids et tailles

- Stock : tant que <b>Mise à jour des stocks</b> est activé, nous envoyons le stock de chaque produit connecté vers l'emplacement <b>aiku-</b> dans Shopify. Pour le changer, ouvrez le canal et appuyez sur <b>Gérer le canal de vente</b>. Vous pouvez aussi y régler <b>Quantité maximale à annoncer</b> et <b>Seuil de stock</b>.
- Poids et tailles : appuyez sur <b>Mettre à jour toutes les dimensions</b> au-dessus de la liste pour renvoyer le poids et la taille de tous vos produits vers Shopify.

## Délier ou retirer un produit

- <b>Dissocier</b> (l'icône de chaîne brisée sur un produit connecté) : le produit reste dans votre liste mais n'est plus connecté. Sa poignée de main devient rouge. Nous cessons de mettre à jour son stock dans Shopify, donc le dernier stock envoyé y reste.
- <b>Retirer le produit</b> (l'icône de crâne sur un produit non connecté) : le retire de <b>Mes produits</b>.
- <b>Dissocier et supprimer (...)</b> : fait les deux pour les produits cochés.

Le produit lui-même reste dans votre boutique Shopify. Si vous ne voulez plus le vendre, archivez-le ou supprimez-le vous-même dans Shopify.

## En cas de problème

Pour voir ce qui s'est passé pour chaque import, ouvrez l'onglet <b>Journaux</b> dans <b>Mes produits</b> : l'icône horloge à droite, à côté de l'onglet <b>Mes produits</b>.

**La poignée de main reste rouge après « Create new product ».** Ouvrez l'onglet <b>Journaux</b> et lisez le message. Les plus fréquents sont ci-dessous.

**Le produit est dans mon interface Shopify mais pas dans ma boutique en ligne.** Nous créons le produit dans votre boutique, mais Shopify ne l'active pas sur vos canaux de vente. Dans Shopify, ouvrez le produit, vérifiez que <b>Status</b> est sur <b>Active</b>, puis dans <b>Publishing</b> sélectionnez <b>Online Store</b> et tout autre canal de vente souhaité, et enregistrez. Pour plusieurs produits, cochez-les dans la liste des produits Shopify et choisissez <b>Make products available</b>.

**A product with the same SKU already exists in my store.** Ne le créez pas à nouveau. Utilisez plutôt <b>Associer à ce produit</b> ou <b>Associez-le à un produit existant dans votre boutique</b>. Ou changez le SKU du produit dans Shopify.

**« No Shopify location, the AW fulfilment service is not installed on this store so stock can not be sent ».** L'application n'est pas complètement installée. Ouvrez le canal et utilisez <b>Cliquez ici pour installer</b>. Voir [L'emplacement de traitement AW dans Shopify](/docs/shopify-fulfilment-location).

**« No variant on Shopify matches this sku ».** Le produit est lié, mais nous ne trouvons plus son SKU dans Shopify. Le SKU a été changé, ou le produit ou la variante a été supprimé dans Shopify. Remettez le SKU en place, ou reliez le produit avec <b>Associer à un autre produit</b>.

**« None of the variants of this Shopify product has the SKU ... »**. Vous avez fait correspondre avec un produit Shopify ayant des options, comme des couleurs, et aucune de ses variantes ne porte notre SKU. Donnez à la variante le SKU de notre produit et refaites correspondre, ou faites correspondre avec un produit sans options.

**« Shopify did not accept our variant because this product has options ... ».** Shopify ne nous a pas laissés remplacer la variante d'un produit ayant ses propres options, comme la taille. Dans Shopify, supprimez les options du produit et refaites correspondre. Si le produit a plusieurs variantes, donnez plutôt à la bonne le SKU de notre produit.

**« This Shopify variant is also stocked at your location ... ».** La variante est aussi en stock à l'un de vos propres emplacements, donc Shopify pourrait y envoyer ses commandes et nous ne les recevrions jamais. Retirez cet emplacement de la variante dans Shopify, même s'il affiche 0, et refaites correspondre.

**« More than one variant of this Shopify product has the sku ... ».** Deux variantes ont le même SKU. Donnez à chaque variante son propre SKU.

**« Throttled ».** Shopify nous a demandé de ralentir parce que beaucoup de changements ont été envoyés d'un coup. Attendez quelques minutes et réessayez.

**« Error in API response: HTTP 502 » ou « 504 ».** Shopify n'a pas répondu à temps. C'est du côté de Shopify. Réessayez plus tard.

**« Could not check whether this product is already in Shopify, nothing was created to avoid a duplicate ».** Nous n'avons pas pu atteindre votre boutique à ce moment-là, donc nous n'avons rien créé. Réessayez plus tard.

**Les descriptions Shopify ne changent pas quand les nôtres changent.** C'est normal. Voir [Ce qu'il advient de vos descriptions de produits](/docs/product-descriptions-after-connecting).

<aside class="wayfinder"><strong>Où cliquer</strong>
<ul>
<li><b>Ajouter des produits :</b> votre canal → <b>Mes produits</b> → <b>Ajouter des produits</b>.</li>
<li><b>Créer dans Shopify :</b> <b>Mes produits</b> → <b>Créer un nouveau produit</b>, ou cochez des produits → <b>Créer un nouveau (...)</b>.</li>
<li><b>Lier à un produit que vous vendez déjà :</b> <b>Mes produits</b> → <b>Associer à ce produit</b>, ou <b>Tout associer au produit par défaut</b>.</li>
<li><b>Voir les erreurs d'import :</b> <b>Mes produits</b> → <b>Journaux</b>.</li>
<li><b>Paramètres de stock :</b> votre canal → <b>Gérer le canal de vente</b>.</li>
</ul>
</aside>
