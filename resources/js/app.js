import {
    initLearnovaCompletionForms,
    initLearnovaLearningTabs,
    initLearnovaVideoPlayers,
} from './video-player';

const bootLearnovaLearning = () => {
    initLearnovaVideoPlayers();
    initLearnovaCompletionForms();
    initLearnovaLearningTabs();
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootLearnovaLearning, { once: true });
} else {
    bootLearnovaLearning();
}

document.addEventListener('livewire:navigated', bootLearnovaLearning);
