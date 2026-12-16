<template>
    <SubscriptionsList kind="charge" title="Charges fixes"
        description="Loyer, assurances, impôts… vos dépenses régulières et prévisibles."
        empty-message="Aucune charge fixe pour le moment. Ajoutez votre loyer ou vos assurances pour les suivre ici." />
</template>

<script setup lang="ts">
import SubscriptionsList from '../components/SubscriptionsList.vue';
</script>