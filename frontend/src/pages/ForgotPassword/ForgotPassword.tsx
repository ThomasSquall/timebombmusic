import React from "react";
import { Link as RouterLink } from "react-router-dom";
import {
  Alert,
  Box,
  Button,
  FormHelperText,
  Link,
  TextField,
} from "@mui/material";
import { useFormik } from "formik";
import * as Yup from "yup";
import { AuthLayout } from "components/layout/AuthLayout";
import { requestPasswordReset } from "services/auth.service";
import { useMounted } from "hooks/utils";

export const ForgotPassword = (): React.ReactElement => {
  const isMounted = useMounted();
  const [sentMessage, setSentMessage] = React.useState<string | null>(null);

  const formik = useFormik({
    initialValues: {
      email: "",
      submit: null,
    },
    validationSchema: Yup.object({
      email: Yup.string()
        .email("Deve essere un'email valida")
        .max(255)
        .required("L'email è obbligatoria"),
    }),
    onSubmit: async (values, helpers): Promise<void> => {
      const { data, error } = await requestPasswordReset(values.email);

      if (!isMounted()) {
        return;
      }

      if (error) {
        helpers.setErrors({ submit: error.message as any });
        helpers.setSubmitting(false);
        return;
      }

      setSentMessage(
        (data as { message?: string } | null)?.message ??
          "Se l'indirizzo è registrato, riceverai a breve un'email con il link per reimpostare la password."
      );
      helpers.setSubmitting(false);
    },
  });

  return (
    <AuthLayout
      title="Password dimenticata"
      subtitle="Inserisci l'email del tuo account: ti invieremo un link per reimpostare la password."
    >
      {sentMessage ? (
        <Alert severity="success">{sentMessage}</Alert>
      ) : (
        <form noValidate onSubmit={formik.handleSubmit}>
          <TextField
            autoFocus
            error={Boolean(formik.touched.email && formik.errors.email)}
            fullWidth
            helperText={formik.touched.email && formik.errors.email}
            label="Indirizzo email"
            margin="normal"
            name="email"
            onBlur={formik.handleBlur}
            onChange={formik.handleChange}
            type="email"
            value={formik.values.email}
          />
          {formik.errors.submit && (
            <Box sx={{ mt: 3 }}>
              <FormHelperText error>
                {formik.errors.submit as string}
              </FormHelperText>
            </Box>
          )}
          <Box sx={{ mt: 2 }}>
            <Button
              disabled={formik.isSubmitting}
              fullWidth
              size="large"
              type="submit"
              variant="contained"
            >
              Invia link di reset
            </Button>
          </Box>
        </form>
      )}
      <Box sx={{ mt: 3, textAlign: "center" }}>
        <Link component={RouterLink} to="/login" variant="body2">
          Torna al login
        </Link>
      </Box>
    </AuthLayout>
  );
};

export default ForgotPassword;
