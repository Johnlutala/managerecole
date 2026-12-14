# Présence et coches de messagerie mobile

Toutes les routes utilisent `Authorization: Bearer <accessToken>`. Le contrôle d'accès
à une conversation reste celui de la messagerie : membre concerné ou direction
autorisée pour l'école.

* `POST /api/rest/v1/mobile/messagerie/presence` : aucun corps requis.
  Réponse 200 : `{"code":"0","message":"Succès","data":[]}`. Le serveur
  enregistre uniquement l'heure UTC de l'utilisateur authentifié. 401 si le
  jeton est absent ou invalide. Un signal toutes les 25 secondes en premier
  plan convient ; la présence expire sans appel de déconnexion.
* `GET /api/rest/v1/mobile/messagerie/conversations/{parent|user}/{personId}/{schoolId}`
  conserve son enveloppe et ses champs et ajoute `data.destinataireEnLigne`
  (`true`, `false` ou `null`) et `data.messages[].luParDestinataire` (`true`,
  `false` ou `null`). Ces mêmes champs sont également renvoyés par le POST
  existant de cette conversation. La consultation conserve son comportement
  existant de marquage des messages reçus comme lus.

`destinataireEnLigne` vaut `true` si le compte destinataire identifiable a
signalé son activité il y a strictement moins de 60 secondes, `false` si son
dernier signal est plus ancien ; il vaut `null` sans signal connu, si le compte
est absent ou indisponible, si l'heure est incohérente, ou si l'interlocuteur
est la direction collective. Le timestamp est arrondi à la seconde : la fenêtre
effective après un signal est donc légèrement inférieure ou égale à 60 secondes.
Ce n'est pas une garantie que l'application soit encore au premier plan.
En particulier, on ne déduit jamais la présence de la direction d'un
administrateur arbitraire, même s'il n'y en a actuellement qu'un.

`luParDestinataire` est renseigné uniquement si l'utilisateur authentifié est
l'expéditeur effectivement enregistré ; sinon il vaut `null`, notamment pour
un message d'un autre administrateur ou dont l'expéditeur a été supprimé.
Pour `MessageParent`, il utilise `luParEcole` pour un message du parent et
`luParParent` pour une réponse. Pour `MessageEcole`, il utilise `lu` et, pour
`MessageProfesseur`, la présence de `luLe`. Les lectures côté direction sont
collectives : elles indiquent qu'un membre de la direction a lu le message,
pas lequel. Le champ existant `deMoi` reste un indicateur du côté de la
conversation et peut donc inclure des messages d'autres administrateurs.

## Déploiement

Sauvegarder et vérifier l'état des migrations, puis déployer le code et exécuter
`php bin/console doctrine:migrations:migrate` dans la procédure normale du
serveur. La migration `Version20261214180000` crée `mobile_presence` avec
une ligne au plus par utilisateur et suppression en cascade du compte.
Son retour arrière supprime ces seuls signaux. Ne pas exécuter la migration
automatiquement lors des tests ; aucune donnée existante n'est modifiée.
Tous les serveurs applicatifs doivent utiliser la même base et des horloges
UTC synchronisées. Aucune charge utile ni aucun contenu de message n'est
journalisé par ces ajouts.
