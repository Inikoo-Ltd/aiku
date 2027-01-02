---
title: Le canal Manuel/API
summary: Créez un canal Manuel/API pour vendre depuis votre propre site, une marketplace ou une application, passez des commandes à la main ou envoyez-les-nous via notre API.
date: 2027-01-02
source_date: 2027-01-02
tags: manuel, api, canal de vente, site propre, jeton api, intégration
category: sales-channels
series: manual
order: 1
shops: awd, dssk, dse
---

<aside class="tldr">
Utilisez un canal <b>Manuel/API</b> quand votre boutique n'est sur aucune des plateformes auxquelles nous nous connectons, ou quand vous voulez saisir les commandes vous-même. Allez dans <b>Canaux</b>, appuyez sur <b>Ajouter un canal de vente</b>, puis sur <b>Créer</b> sur la carte <b>Manual/API</b> et donnez-lui un nom. Vous ajoutez ensuite des produits à <b>Mes produits</b>, ajoutez vos acheteurs comme <b>Clients</b> et créez des commandes pour eux, à la main ou via l'API.
</aside>

## Quand utiliser un canal Manuel/API

Un canal Manuel/API n'est lié à aucune boutique. Rien n'est importé vers un site et aucune commande n'arrive d'elle-même. Utilisez-le quand :

- Vous vendez sur votre propre site, sur une marketplace à laquelle nous ne nous connectons pas, sur les réseaux sociaux ou par téléphone, et voulez nous envoyer chaque commande vous-même.
- Vous avez votre propre système ou développeur et voulez nous envoyer des commandes via notre API.

Si votre boutique est sur une plateforme affichée sur la page <b>Ajouter un canal de vente</b>, comme Shopify, WooCommerce, eBay ou TikTok Shop, connectez plutôt cette plateforme. Les produits sont alors importés pour vous et les commandes arrivent d'elles-mêmes.

Vous pouvez avoir plusieurs canaux Manuel/API, par exemple un par site.

## Créer le canal

1. Ouvrez <b>Canaux</b> dans le menu. Vous voyez la liste de vos <b>Canaux de vente</b>.
2. Appuyez sur <b>Ajouter un canal de vente</b>. La page affiche <b>Sélectionnez le canal que vous souhaitez créer</b>.
3. Sur la carte <b>Manual/API</b>, appuyez sur <b>Créer</b>.
4. Une fenêtre <b>Créer une plateforme manuelle</b> s'ouvre. Tapez un nom pour le canal, par exemple le nom de votre site. Le nom peut compter jusqu'à 28 caractères.
5. Appuyez sur <b>Créer</b>.

<!-- screenshot: la page Add Sales Channel avec la carte Manual/API et son bouton Create, et la fenêtre Create platform manual -->

Vous voyez le message <b>Votre boutique manuelle a été créée.</b> et la page du canal s'ouvre.

Chacun de vos canaux a besoin de son propre nom. Si le nom est déjà utilisé par un autre de vos canaux, la fenêtre affiche une erreur. Choisissez un nom différent.

## La page de votre canal

La page du canal a le nom de votre canal comme titre et le titre <b>Gestion des commandes manuelles/API</b>. Elle affiche trois encadrés, chacun avec un lien <b>Afficher tout</b> :

- <b>Commandes</b> : les commandes que vous avez passées dans ce canal.
- <b>Clients</b> : les personnes à qui vous envoyez des commandes.
- <b>Produits</b> : les produits dans votre liste <b>Mes produits</b>.

Dans le menu, sous le nom du canal, vous trouvez :

- <b>Paniers</b> : les commandes que vous avez commencées et pas encore payées.
- <b>Mes produits</b> : les produits que vous vendez dans ce canal. Voir [Gérer les produits sur le canal Manuel/API](/docs/managing-products-on-the-manual-channel).
- <b>Clients</b> : vos acheteurs. Voir [Gérer les clients](/docs/managing-clients).
- <b>Commandes</b> : vos commandes passées. Voir [Passer des commandes manuellement](/docs/placing-orders-manually).
- <b>API</b> : jetons et documentation pour connecter votre propre système. Le bouton <b>API</b> en haut de la page du canal, à côté de <b>Modifier</b>, ouvre la même page. Quand la fenêtre est étroite ou que le chat est ouvert à côté de la page, le menu peut n'afficher que des icônes, sans les noms : utilisez le bouton ou cherchez l'icône de prise.

La façon habituelle de procéder :

1. Ajoutez les produits que vous vendez à <b>Mes produits</b> avec <b>Ajouter des produits</b>. C'est nécessaire pour l'API. Pour les commandes que vous saisissez vous-même, c'est facultatif : le panier vous permet de choisir n'importe quel produit que nous vendons.
2. Quand vous recevez une commande, ouvrez <b>Clients</b>, trouvez votre acheteur ou ajoutez-le.
3. Sur la page du client, appuyez sur <b>Créer une commande</b>, ajoutez les produits et les quantités, et payez.

## Changer le nom ou fermer le canal

Pour renommer le canal, appuyez sur <b>Modifier</b> sur la page du canal et changez <b>Nom de la boutique</b>.

Pour fermer un canal, allez dans <b>Canaux</b> et appuyez sur le bouton de fermeture dans la colonne <b>Action</b> (infobulle <b>Fermer le canal</b>). La fenêtre <b>Fermer ce canal ?</b> explique ce que la fermeture entraîne ; saisissez le nom du canal et appuyez sur <b>Fermer le canal</b>. Un canal fermé quitte le menu. Vos commandes et factures passées sont conservées.

## Connecter votre propre système avec l'API

L'API permet à votre site ou application de faire d'elle-même ce que vous faites sur les pages du canal : lire notre catalogue de produits avec les prix en direct, ajouter des produits à <b>Mes produits</b>, créer et changer des clients, créer des commandes, y ajouter des produits, les soumettre et les suivre. Vous pouvez aussi télécharger votre liste <b>Mes produits</b> en CSV ou en flux JSON pour charger des produits dans votre propre site. Les deux flux donnent aussi les données de sécurité de chaque produit : personne responsable dans l'UE, fabricant, avertissements, mode d'emploi et liens vers les documents de sécurité. Voir [Exporter les données et images produits](/docs/exporting-product-data).

Ouvrez <b>API</b> sous votre canal. La page comporte ces onglets :

- <b>Aperçu</b> : comment se connecter, l'adresse de base de l'API et le bouton <b>Documentation de l'API</b>. La documentation liste chaque point de terminaison avec des exemples.
- <b>Jetons d'API</b> : les jetons de ce canal.
- <b>Appels API</b> : les requêtes faites par votre système.
- <b>Historique</b> : les changements effectués sur votre compte.

Commencez par les clients : chaque commande API appartient à un client, votre système crée donc d'abord le client. [Créer des clients avec l'API](/docs/creating-clients-with-the-api) donne un exemple complet de requête et de réponse, chaque champ et le sens de chaque erreur.

### Obtenir un jeton

1. Appuyez sur <b>Générer un jeton API</b>.
2. Si le jeton ne sert qu'à lire des données, cochez <b>Lecture seule (impossible de créer, modifier ou soumettre des commandes)</b>.
3. Appuyez sur <b>Cliquez pour générer</b>.
4. Copiez le jeton avec l'icône de copie et gardez-le en lieu sûr. La fenêtre indique <b>Mettez ce jeton dans un endroit sûr, vous ne pourrez plus le revoir.</b> Le libellé court dans la liste des jetons n'est qu'un nom, pas le jeton.

Envoyez le jeton avec chaque requête dans l'en-tête <b>Authorization: Bearer</b> suivi de votre jeton. Chaque jeton appartient à un seul canal : les produits, clients et commandes que votre système crée vont vers ce canal. Pour empêcher un jeton de fonctionner, supprimez-le dans l'onglet <b>Jetons d'API</b>.

<!-- screenshot: l'onglet Overview de la page API avec les boutons API documentation et Generate API token -->

### Tester d'abord en staging

L'onglet <b>Aperçu</b> comporte aussi <b>Ouvrir le miroir de préproduction</b>. Le staging est une copie distincte du site où vous pouvez tester sans vraies commandes ni paiements. Connectez-vous avec le même e-mail et mot de passe. Le staging est réinitialisé régulièrement avec une copie fraîche, ce qui efface ce que vous y avez créé. Les jetons du site réel ne fonctionnent pas en staging : générez un jeton séparé sur le staging, et un nouveau après chaque réinitialisation. L'adresse de base du staging est indiquée dans l'onglet <b>Aperçu</b>.

### Comment les commandes API sont payées

Quand votre système soumet une commande, nous la payons d'abord depuis le solde de votre compte, puis depuis vos cartes enregistrées. Ajoutez une carte avant de commencer. Une fois que vous avez un jeton, le menu affiche <b>Cartes enregistrées</b>. Tant qu'aucune carte n'est enregistrée, la page API affiche <b>Vous n'avez pas encore de cartes enregistrées.</b> avec un bouton <b>Ajouter une carte</b>.

Si ni votre solde ni vos cartes ne couvrent la commande, elle est marquée <b>Non payé</b> et ne part pas vers l'entrepôt. Ajoutez de l'argent à votre solde avec <b>Recharger</b>, ouvrez la commande et appuyez sur <b>Payer … avec solde</b>. Le bouton s'affiche quand votre solde couvre le montant dû.

## En cas de problème

- <b>Le nom est déjà pris quand je crée le canal.</b> Un autre de vos canaux ouverts porte ce nom. Tapez un nom différent. Le nom d'un canal fermé peut être réutilisé.
- <b>Mes commandes n'arrivent pas d'elles-mêmes.</b> Un canal Manuel/API ne récupère jamais de commandes depuis un site. Créez-les sur la page du client, ou envoyez-les depuis votre système via l'API. Si vous vendez sur une plateforme affichée sur la page <b>Ajouter un canal de vente</b>, connectez cette plateforme comme son propre canal.
- <b>Mes produits ne sont pas sur mon site.</b> Nous n'importons rien depuis un canal Manuel/API. Chargez-les vous-même dans votre site, avec le téléchargement CSV sur <b>Mes produits</b> ou via l'API.
- <b>J'ai perdu mon jeton API.</b> Il ne peut pas être réaffiché. Générez un nouveau jeton, mettez-le dans votre système et supprimez l'ancien.
- <b>L'API refuse de créer un client.</b> Envoyez l'adresse dans un objet <b>address</b>, avec le pays sous forme de code ISO dans <b>country_code</b>, par exemple <b>GB</b>. Voir [Créer des clients avec l'API](/docs/creating-clients-with-the-api).
- <b>L'API répond que je ne peux pas créer ou changer de commandes.</b> Le jeton est en lecture seule. Générez un jeton sans <b>Lecture seule</b> coché.
- <b>L'API refuse mes requêtes pendant un moment.</b> Chaque jeton peut faire jusqu'à 120 requêtes par minute. Ralentissez votre système et réessayez après une minute.
- <b>L'API indique « This order has no products yet ».</b> Ajoutez au moins un produit à la commande avant de la soumettre.
- <b>L'API indique « Unable to find related portfolio item ».</b> Via l'API, vous ajoutez un produit à une commande par son élément <b>Mes produits</b>, pas par le produit lui-même. Ajoutez d'abord le produit à <b>Mes produits</b> et utilisez l'identifiant de cet élément.
- <b>L'API indique qu'une autre transaction avec le même produit existe déjà.</b> Le produit est déjà sur la commande. Changez la quantité de cette ligne plutôt que de l'ajouter à nouveau.
- <b>L'API indique que la commande « is already in the 'submitted' state and cannot be updated ».</b> Les commandes soumises ne peuvent pas être changées ou supprimées via l'API. Demandez-nous dans le chat de notre site si la commande doit changer.
- <b>Ma commande API affiche Unpaid.</b> Votre solde et vos cartes enregistrées ne l'ont pas couverte. Rechargez votre solde, ouvrez la commande et appuyez sur <b>Payer … avec solde</b>, et vérifiez que votre carte enregistrée est toujours valide.
