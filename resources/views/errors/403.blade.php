@include('errors.layout', ['title' => 'Geen toegang', 'message' => $exception->getMessage() ?: 'Je hebt geen toegang tot deze pagina.'])
