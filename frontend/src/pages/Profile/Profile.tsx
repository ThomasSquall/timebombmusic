import React, { useState } from "react";
import {
  Box,
  Typography,
  Container,
  TextField,
  Button,
  Snackbar,
  Alert,
  AlertColor,
} from "@mui/material";
import {
  ApiResponseWithStatus,
  changePassword,
} from "../../services/user.service";
import { useAuth } from "../../contexts/jwt-provider";

const getChangePasswordError = (response: ApiResponseWithStatus): string => {
  const errors = response.validationErrors;
  if (response.status === 422 && errors) {
    if (errors.current_password?.length) {
      return "La password corrente non è corretta.";
    }
    const first = Object.values(errors).flat()[0];
    if (first) {
      return first;
    }
  }
  if (response.status === 401) {
    return "Sessione scaduta: effettua di nuovo l'accesso.";
  }
  if (response.status === null) {
    return "Impossibile contattare il server. Riprova.";
  }
  return response.error?.message ?? "Errore durante il cambio password.";
};

export const Profile: React.FC = () => {
  const [currentPassword, setCurrentPassword] = useState("");
  const [newPassword, setNewPassword] = useState("");
  const [confirmNewPassword, setConfirmNewPassword] = useState("");
  const [snackbarOpen, setSnackbarOpen] = useState(false);
  const [snackbarMessage, setSnackbarMessage] = useState("");
  const [snackbarSeverity, setSnackbarSeverity] =
    useState<AlertColor>("success");

  const [submitting, setSubmitting] = useState(false);

  const { getAccessTokenSilently, setSessionToken } = useAuth();

  const showMessage = (message: string, severity: AlertColor) => {
    setSnackbarMessage(message);
    setSnackbarSeverity(severity);
    setSnackbarOpen(true);
  };

  const handlePasswordChange = async () => {
    if (submitting) {
      return;
    }
    if (!currentPassword || !newPassword || !confirmNewPassword) {
      showMessage("Tutti i campi sono obbligatori.", "error");
      return;
    }
    if (newPassword.length < 8) {
      showMessage("La nuova password deve contenere almeno 8 caratteri.", "error");
      return;
    }
    if (newPassword !== confirmNewPassword) {
      showMessage("Le password non coincidono.", "error");
      return;
    }

    setSubmitting(true);
    try {
      const accessToken = await getAccessTokenSilently();
      if (!accessToken) {
        showMessage("Sessione scaduta: effettua di nuovo l'accesso.", "error");
        return;
      }

      const response = await changePassword({
        accessToken,
        currentPassword,
        newPassword,
        confirmNewPassword,
      });

      if (response.error) {
        showMessage(getChangePasswordError(response), "error");
        return;
      }

      // The backend invalidates every older token and returns a fresh one.
      const newToken = (response.data as { token?: string } | null)?.token;
      if (newToken) {
        await setSessionToken(newToken);
      }

      showMessage("La password è stata cambiata con successo.", "success");
      setCurrentPassword("");
      setNewPassword("");
      setConfirmNewPassword("");
    } catch (err) {
      showMessage("Un errore è occorso durante il cambio password.", "error");
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <Container maxWidth="lg">
      <Box sx={{ pt: 3 }}>
        <Typography variant="h1">Profilo utente</Typography>
        <Box sx={{ pt: 3 }}>
          <Typography variant="h5" mb={4}>
            Cambia Password
          </Typography>
          <form>
            <TextField
              label="Password corrente"
              type="password"
              fullWidth
              variant="outlined"
              sx={{ mb: 2 }}
              value={currentPassword}
              onChange={(e) => setCurrentPassword(e.target.value)}
            />
            <TextField
              label="Nuova Password"
              type="password"
              fullWidth
              variant="outlined"
              sx={{ mb: 2 }}
              value={newPassword}
              onChange={(e) => setNewPassword(e.target.value)}
            />
            <TextField
              label="Conferma Nuova Password"
              type="password"
              fullWidth
              variant="outlined"
              sx={{ mb: 2 }}
              value={confirmNewPassword}
              onChange={(e) => setConfirmNewPassword(e.target.value)}
            />
            <Button
              variant="contained"
              style={{ color: "white" }}
              onClick={handlePasswordChange}
              disabled={submitting}
            >
              Cambia
            </Button>
          </form>
        </Box>
      </Box>
      <Snackbar
        open={snackbarOpen}
        autoHideDuration={6000}
        onClose={() => setSnackbarOpen(false)}
      >
        <Alert
          onClose={() => setSnackbarOpen(false)}
          severity={snackbarSeverity}
        >
          {snackbarMessage}
        </Alert>
      </Snackbar>
    </Container>
  );
};

export default Profile;
