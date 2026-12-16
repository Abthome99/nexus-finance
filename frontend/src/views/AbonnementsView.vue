<template>
    <SubscriptionsList kind="subscription" title="Abonnements"
        description="Streaming, sport, logiciels… vos abonnements récurrents et their renouvellements."
        empty-message="Aucun abonnement pour le moment. Ajoutez vos services récurrents (Netflix, Spotify…) pour en suivre les coûts et échéances." />
</template>

<script setup lang="ts">
import SubscriptionsList from '../components/SubscriptionsList.vue';
</script>